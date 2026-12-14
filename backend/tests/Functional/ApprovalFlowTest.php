<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class ApprovalFlowTest extends WebTestCase
{
    public function testThreeStageMakerCheckerWorkflowAndSodEnforcement(): void
    {
        $client = self::createClient();
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        $application = new Application($kernel);
        (new CommandTester($application->find('app:seed-rbac')))->execute([]);

        $suffix = bin2hex(random_bytes(4));
        $makerEmail = "maker_{$suffix}@example.com";
        $reviewerEmail = "reviewer_{$suffix}@example.com";
        $approverEmail = "approver_{$suffix}@example.com";
        $pass = 'GarudaApproval#2026!';

        // Create Admin (has approvals:read_all, approvals:review, approvals:approve) for Reviewer and Approver actors
        (new CommandTester($application->find('app:create-admin')))->execute(['email' => $reviewerEmail, '--password' => $pass]);
        (new CommandTester($application->find('app:create-admin')))->execute(['email' => $approverEmail, '--password' => $pass]);

        // Register Maker (ROLE_USER)
        $client->request('POST', '/api/v1/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.2.0.10',
        ], json_encode(['email' => $makerEmail, 'password' => $pass, 'full_name' => 'Maker User'], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $login = static function (string $email, string $ip) use ($client, $pass): string {
            $client->request('POST', '/api/v1/auth/login', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'REMOTE_ADDR' => $ip,
            ], json_encode(['email' => $email, 'password' => $pass], \JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            /** @var array{access_token: string} $data */
            $data = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

            return $data['access_token'];
        };

        $makerToken = $login($makerEmail, '10.2.0.11');
        $reviewerToken = $login($reviewerEmail, '10.2.0.12');
        $approverToken = $login($approverEmail, '10.2.0.13');

        // 1. Maker creates & submits an approval request
        $client->request('POST', '/api/v1/approvals', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$makerToken,
            'HTTP_IDEMPOTENCY_KEY' => 'apr_create_'.$suffix,
            'REMOTE_ADDR' => '10.2.0.11',
        ], json_encode([
            'title' => 'Cloud Production Cluster Expansion',
            'payload_summary' => 'Add 2 worker nodes for peak traffic.',
            'category' => 'procurement',
            'amount' => '45000000',
            'currency' => 'IDR',
            'submit' => true,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, status: string} $created */
        $created = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('submitted', $created['status']);

        // 2. SoD: Maker cannot review their own request -> 403
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/transition', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$makerToken,
            'REMOTE_ADDR' => '10.2.0.11',
        ], json_encode(['action' => 'forward_to_approver'], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // 3. Reviewer requests revision -> revision_requested
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/transition', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$reviewerToken,
            'REMOTE_ADDR' => '10.2.0.12',
        ], json_encode(['action' => 'request_revision', 'comment' => 'Add cost breakdown'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        // 4. Maker uploads supporting document, edits, and resubmits
        $tmpPng = tempnam(sys_get_temp_dir(), 'apr_att_');
        self::assertNotFalse($tmpPng);
        file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
        $uploadedFile = new UploadedFile($tmpPng, 'evidence.png', 'image/png', null, true);
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/attachments', [], ['file' => $uploadedFile], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$makerToken,
            'REMOTE_ADDR' => '10.2.0.11',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, original_name: string, mime_type: string} $attachment */
        $attachment = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('image/png', $attachment['mime_type']);

        // Reviewer cannot upload to Maker's request -> 403
        $tmpPng2 = tempnam(sys_get_temp_dir(), 'apr_att2_');
        self::assertNotFalse($tmpPng2);
        file_put_contents($tmpPng2, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/attachments', [], ['file' => new UploadedFile($tmpPng2, 'other.png', 'image/png', null, true)], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$reviewerToken,
            'REMOTE_ADDR' => '10.2.0.12',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        @unlink($tmpPng2);

        // Reviewer can preview/download the attachment
        $client->request('GET', '/api/v1/approvals/'.$created['id'].'/attachments/'.$attachment['id'], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$reviewerToken,
            'REMOTE_ADDR' => '10.2.0.12',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $client->getResponse()->headers->get('Content-Type'));

        // Reviewer adds a pinned region annotation on the attachment
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/attachments/'.$attachment['id'].'/comments', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$reviewerToken,
            'REMOTE_ADDR' => '10.2.0.12',
        ], json_encode([
            'comment' => 'Clarify vendor quote line 2',
            'anchor_type' => 'region',
            'x' => 12.5,
            'y' => 24.0,
            'width' => 30.0,
            'height' => 15.0,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        /** @var array{id: string, resolved: bool} $attComment */
        $attComment = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertFalse($attComment['resolved']);

        // Maker replies inside the annotation thread
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/attachments/'.$attachment['id'].'/comments', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$makerToken,
            'REMOTE_ADDR' => '10.2.0.11',
        ], json_encode([
            'comment' => 'Updated quote line 2 with vendor breakdown.',
            'parent_id' => $attComment['id'],
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // Maker resolves the annotation
        $client->request('PATCH', '/api/v1/approvals/'.$created['id'].'/attachments/'.$attachment['id'].'/comments/'.$attComment['id'].'/resolve', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$makerToken,
            'REMOTE_ADDR' => '10.2.0.11',
        ]);
        self::assertResponseIsSuccessful();
        /** @var array{resolved: bool} $resolvedComment */
        $resolvedComment = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertTrue($resolvedComment['resolved']);

        $client->request('PATCH', '/api/v1/approvals/'.$created['id'], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$makerToken,
            'REMOTE_ADDR' => '10.2.0.11',
        ], json_encode([
            'title' => 'Cloud Production Cluster Expansion (Updated)',
            'payload_summary' => 'Add 2 worker nodes ($1500/mo each).',
            'category' => 'procurement',
            'amount' => '45000000',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/transition', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$makerToken,
            'REMOTE_ADDR' => '10.2.0.11',
        ], json_encode(['action' => 'resubmit'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        // 5. Reviewer forwards to Approver -> pending_approval
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/transition', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$reviewerToken,
            'REMOTE_ADDR' => '10.2.0.12',
        ], json_encode(['action' => 'forward_to_approver', 'comment' => 'Looks solid'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        // 6. SoD: Same Reviewer cannot self-approve -> 403
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/transition', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$reviewerToken,
            'REMOTE_ADDR' => '10.2.0.12',
        ], json_encode(['action' => 'approve'], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // 7. Distinct Approver approves -> approved
        $client->request('POST', '/api/v1/approvals/'.$created['id'].'/transition', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$approverToken,
            'REMOTE_ADDR' => '10.2.0.13',
        ], json_encode(['action' => 'approve', 'comment' => 'Approved for Q4'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        /** @var array{status: string, history: list<array<string, mixed>>} $final */
        $final = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('approved', $final['status']);
        self::assertGreaterThanOrEqual(5, \count($final['history']));
    }
}
