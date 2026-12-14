<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Predis\ClientInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class SecurityAndAuthFlowTest extends WebTestCase
{
    public function testOpenApiDocsAndSpecAreAccessibleInTestEnv(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/doc');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/api/doc.json');
        self::assertResponseIsSuccessful();

        /** @var array{openapi: string, paths: array<string, mixed>} $spec */
        $spec = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('openapi', $spec);
        self::assertArrayHasKey('/api/v1/auth/login', $spec['paths']);
    }

    public function testHealthAndSecurityHeaders(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health/ready');

        self::assertResponseIsSuccessful();
        $response = $client->getResponse();
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
        self::assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    public function testUnauthenticatedRequestReturnsProblemJson(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/auth/me');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertSame('application/problem+json', $client->getResponse()->headers->get('Content-Type'));

        /** @var array{error_code: string, detail: string} $enBody */
        $enBody = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('auth.token_required', $enBody['error_code']);
        self::assertSame('Authentication token is required.', $enBody['detail']);

        $client->request('GET', '/api/v1/auth/me', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'id']);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        /** @var array{error_code: string, detail: string} $idBody */
        $idBody = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('auth.token_required', $idBody['error_code']);
        self::assertSame('Token autentikasi diperlukan.', $idBody['detail']);
    }

    public function testFullAuthRbacAndRefreshReuseRevocationFlow(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('TRUNCATE TABLE user_sessions, user_roles, role_permissions, users, roles, permissions, audit_logs CASCADE');

        /** @var ClientInterface $redis */
        $redis = $container->get(ClientInterface::class);
        $redis->flushdb();

        $email = 'enterprise@garudabase.dev';
        $password = 'EnterprisePass123!';

        // 1. Register
        $client->request('POST', '/api/v1/auth/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'email' => $email,
            'password' => $password,
        ], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // 2. Login
        $client->request('POST', '/api/v1/auth/login', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'email' => $email,
            'password' => $password,
        ], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        /** @var array{access_token: string, refresh_token: string, session_id: string} $tokens */
        $tokens = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertNotEmpty($tokens['access_token']);
        self::assertNotEmpty($tokens['refresh_token']);

        // 3. Access /me & update profile with Bearer token
        $client->request('GET', '/api/v1/auth/me', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
        ]);
        self::assertResponseIsSuccessful();

        $client->request('PATCH', '/api/v1/auth/me', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
        ], json_encode(['fullName' => 'Supardi Enterprise'], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Supardi Enterprise', (string) $client->getResponse()->getContent());

        // 3b. Avatar upload: reject invalid file, accept valid PNG
        $badTmp = tempnam(sys_get_temp_dir(), 'bad_');
        self::assertIsString($badTmp);
        file_put_contents($badTmp, '<?php echo "hack"; ?>');
        $client->request('POST', '/api/v1/auth/me/avatar', [], [
            'file' => new UploadedFile($badTmp, 'shell.php', 'application/x-php', null, true),
        ], ['HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token']]);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        @unlink($badTmp);

        $pngTmp = tempnam(sys_get_temp_dir(), 'png_');
        self::assertIsString($pngTmp);
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        self::assertNotFalse($pngBytes);
        file_put_contents($pngTmp, $pngBytes);
        $client->request('POST', '/api/v1/auth/me/avatar', [], [
            'file' => new UploadedFile($pngTmp, 'avatar.png', 'image/png', null, true),
        ], ['HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token']]);
        self::assertResponseIsSuccessful();
        @unlink($pngTmp);

        $client->request('GET', '/api/v1/auth/me/avatar', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $client->getResponse()->headers->get('Content-Type'));

        // 4. Access /roles and /admin/users without permissions -> 403 Forbidden
        $client->request('GET', '/api/v1/roles', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/api/v1/admin/users', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // 5. Refresh token rotation
        $oldRefreshToken = $tokens['refresh_token'];
        $client->request('POST', '/api/v1/auth/refresh', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'refreshToken' => $oldRefreshToken,
        ], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        // 6. Reuse old refresh token -> 401 & immediate session revocation
        $client->request('POST', '/api/v1/auth/refresh', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'refreshToken' => $oldRefreshToken,
        ], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // 7. Old access token must now be rejected because session was revoked in Redis
        $client->request('GET', '/api/v1/auth/me', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // 8. Password reset request always returns 202 (prevents user enumeration)
        $client->request('POST', '/api/v1/auth/password-reset/request', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'email' => 'nonexistent@garudabase.dev',
        ], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);

        // 9. Invalid email verification token returns 400 with localized error_code
        $client->request('POST', '/api/v1/auth/verify-email', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'id',
        ], json_encode(['token' => 'invalid-token'], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testMfaSetupVerifyAndTwoStepLoginFlow(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('TRUNCATE TABLE user_sessions, user_roles, role_permissions, users, roles, permissions, audit_logs CASCADE');

        /** @var ClientInterface $redis */
        $redis = $container->get(ClientInterface::class);
        $redis->flushdb();

        $email = 'mfa@garudabase.dev';
        $password = 'MfaSecurePass123!';

        $client->request('POST', '/api/v1/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.10',
        ], json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $client->request('POST', '/api/v1/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.10',
        ], json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        /** @var array{access_token: string} $loginBody */
        $loginBody = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        // Setup MFA
        $client->request('POST', '/api/v1/auth/mfa/setup', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$loginBody['access_token'],
            'REMOTE_ADDR' => '10.0.0.10',
        ]);
        self::assertResponseIsSuccessful();

        /** @var array{secret: non-empty-string, provisioning_uri: string} $mfaSetup */
        $mfaSetup = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('otpauth://totp/', $mfaSetup['provisioning_uri']);

        // Verify MFA with live TOTP code
        $totp = TOTP::createFromSecret($mfaSetup['secret']);
        $code = $totp->now();

        $client->request('POST', '/api/v1/auth/mfa/verify', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$loginBody['access_token'],
            'REMOTE_ADDR' => '10.0.0.10',
        ], json_encode(['code' => $code], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"verified":true', (string) $client->getResponse()->getContent());

        // Login without MFA code must fail with auth.mfa_required
        $client->request('POST', '/api/v1/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.11',
        ], json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertStringContainsString('auth.mfa_required', (string) $client->getResponse()->getContent());

        // Login with valid MFA code succeeds
        $client->request('POST', '/api/v1/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.12',
        ], json_encode(['email' => $email, 'password' => $password, 'mfaCode' => $code], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
    }

    public function testChangePasswordSessionsAnonymizeAndAdminFlows(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('TRUNCATE TABLE user_sessions, user_roles, role_permissions, users, roles, permissions, audit_logs CASCADE');

        /** @var ClientInterface $redis */
        $redis = $container->get(ClientInterface::class);
        $redis->flushdb();

        $kernel = $client->getKernel();
        $application = new Application($kernel);

        $seedTester = new CommandTester($application->find('app:seed-rbac'));
        $seedTester->execute([]);
        self::assertSame(0, $seedTester->getStatusCode());

        $adminEmail = 'superadmin@garudabase.dev';
        $adminPass = 'AdminStrong123!';
        $createAdminTester = new CommandTester($application->find('app:create-admin'));
        $createAdminTester->execute([
            'email' => $adminEmail,
            '--password' => $adminPass,
        ]);
        self::assertSame(0, $createAdminTester->getStatusCode());

        // Register a regular user
        $userEmail = 'member@garudabase.dev';
        $userPass = 'MemberPass123!';
        $newUserPass = 'MemberPass456!';
        $client->request('POST', '/api/v1/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.20',
        ], json_encode(['email' => $userEmail, 'password' => $userPass], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        /** @var array{id: string} $registeredUser */
        $registeredUser = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        // Regular user login, list sessions, change password, revoke all sessions
        $client->request('POST', '/api/v1/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.20',
        ], json_encode(['email' => $userEmail, 'password' => $userPass], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        /** @var array{access_token: string} $userTokens */
        $userTokens = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        $client->request('GET', '/api/v1/sessions', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$userTokens['access_token'],
            'REMOTE_ADDR' => '10.0.0.20',
        ]);
        self::assertResponseIsSuccessful();

        $client->request('POST', '/api/v1/auth/change-password', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$userTokens['access_token'],
            'REMOTE_ADDR' => '10.0.0.20',
        ], json_encode(['currentPassword' => $userPass, 'newPassword' => $newUserPass], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        // Login with new password
        $client->request('POST', '/api/v1/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.21',
        ], json_encode(['email' => $userEmail, 'password' => $newUserPass], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        /** @var array{access_token: string} $newUserTokens */
        $newUserTokens = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        // Admin login & RBAC endpoints
        $client->request('POST', '/api/v1/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.30',
        ], json_encode(['email' => $adminEmail, 'password' => $adminPass], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        /** @var array{access_token: string} $adminTokens */
        $adminTokens = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        foreach (['/api/v1/admin/users', '/api/v1/roles', '/api/v1/audit-logs'] as $adminRoute) {
            $client->request('GET', $adminRoute, [], [], [
                'HTTP_AUTHORIZATION' => 'Bearer '.$adminTokens['access_token'],
                'REMOTE_ADDR' => '10.0.0.30',
            ]);
            self::assertResponseIsSuccessful();
        }

        // Admin reset MFA on regular user (also revokes active sessions)
        $client->request('POST', '/api/v1/admin/users/'.$registeredUser['id'].'/reset-mfa', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$adminTokens['access_token'],
            'REMOTE_ADDR' => '10.0.0.30',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        // Old user session is now revoked -> 401
        $client->request('DELETE', '/api/v1/auth/me', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$newUserTokens['access_token'],
            'REMOTE_ADDR' => '10.0.0.21',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // Re-login and anonymize account (GDPR/UU PDP)
        $client->request('POST', '/api/v1/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.22',
        ], json_encode(['email' => $userEmail, 'password' => $newUserPass], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        /** @var array{access_token: string} $finalUserTokens */
        $finalUserTokens = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        // Personal Access Token (API Key) + Idempotency-Key middleware
        $idempotencyKey = 'idem_test_pat_12345678';
        $patPayload = json_encode(['name' => 'CI Automation Key', 'expires_in_days' => 30], JSON_THROW_ON_ERROR);

        $client->request('POST', '/api/v1/auth/tokens', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$finalUserTokens['access_token'],
            'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
            'REMOTE_ADDR' => '10.0.0.22',
        ], $patPayload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, plain_token: string, token_prefix: string} $createdPat */
        $createdPat = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('gb_pat_', $createdPat['plain_token']);

        // Idempotent replay with same payload & key returns exact cached response + header
        $client->request('POST', '/api/v1/auth/tokens', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$finalUserTokens['access_token'],
            'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
            'REMOTE_ADDR' => '10.0.0.22',
        ], $patPayload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame('true', $client->getResponse()->headers->get('Idempotency-Replayed'));
        /** @var array{id: string, plain_token: string} $replayedPat */
        $replayedPat = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($createdPat['id'], $replayedPat['id']);

        // Idempotency-Key reused with different payload -> 409 Conflict
        $client->request('POST', '/api/v1/auth/tokens', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$finalUserTokens['access_token'],
            'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
            'REMOTE_ADDR' => '10.0.0.22',
        ], json_encode(['name' => 'Different Payload'], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);

        // Authenticate /api/v1/auth/me using X-Api-Key
        $client->request('GET', '/api/v1/auth/me', [], [], [
            'HTTP_X_API_KEY' => $createdPat['plain_token'],
            'REMOTE_ADDR' => '10.0.0.23',
        ]);
        self::assertResponseIsSuccessful();

        // List & revoke PAT
        $client->request('GET', '/api/v1/auth/tokens', [], [], [
            'HTTP_X_API_KEY' => $createdPat['plain_token'],
            'REMOTE_ADDR' => '10.0.0.23',
        ]);
        self::assertResponseIsSuccessful();

        $client->request('DELETE', '/api/v1/auth/tokens/'.$createdPat['id'], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$finalUserTokens['access_token'],
            'REMOTE_ADDR' => '10.0.0.22',
        ]);
        self::assertResponseIsSuccessful();

        // Revoked PAT -> 401
        $client->request('GET', '/api/v1/auth/me', [], [], [
            'HTTP_X_API_KEY' => $createdPat['plain_token'],
            'REMOTE_ADDR' => '10.0.0.23',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->request('DELETE', '/api/v1/auth/me', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$finalUserTokens['access_token'],
            'REMOTE_ADDR' => '10.0.0.22',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }
}
