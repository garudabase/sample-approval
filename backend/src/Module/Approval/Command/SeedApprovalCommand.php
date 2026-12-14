<?php

declare(strict_types=1);

namespace App\Module\Approval\Command;

use App\Module\AccessControl\Entity\Role;
use App\Module\Approval\Entity\ApprovalHistory;
use App\Module\Approval\Entity\ApprovalRequest;
use App\Module\Auth\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:seed-approval',
    description: 'Seed realistic 3-stage Maker-Checker approval requests and actors (idempotent).',
)]
final class SeedApprovalCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $existingCount = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(ApprovalRequest::class, 'a')
            ->getQuery()
            ->getSingleScalarResult();

        if ($existingCount >= 5) {
            $io->note(sprintf('Approval database already has %d requests. Skipping seed.', $existingCount));

            return Command::SUCCESS;
        }

        $userRole = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_USER']);
        $reviewerRole = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_REVIEWER']);
        $approverRole = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_APPROVER']);

        $maker = $this->findOrCreateUser('maker.rina@acme-corp.id', 'Rina Kusuma (Maker)', 'DemoUser#2026!', $userRole);
        $reviewer = $this->findOrCreateUser('reviewer.andi@garudabase.dev', 'Andi Pratama (Reviewer)', 'DemoReviewer#2026!', $reviewerRole);
        $approver = $this->findOrCreateUser('approver.siti@garudabase.dev', 'Siti Nurhaliza (Approver)', 'DemoApprover#2026!', $approverRole);

        $samples = [
            [
                'title' => 'Q4 Cloud Infrastructure Reserve Capacity (AWS ap-southeast-3)',
                'category' => 'procurement',
                'amount' => '185000000.00',
                'summary' => '1-year Savings Plan for Kubernetes worker nodes and RDS PostgreSQL Multi-AZ production cluster.',
                'status' => ApprovalRequest::STATUS_PENDING_APPROVAL,
                'reviewer' => $reviewer,
                'approver' => null,
                'history' => [
                    ['actor' => $maker, 'stage' => 'requester', 'action' => 'submitted', 'comment' => 'Submitted Q4 infrastructure budget justification.'],
                    ['actor' => $reviewer, 'stage' => 'reviewer', 'action' => 'forward_to_approver', 'comment' => 'Vendor quote and FinOps forecast verified.'],
                ],
            ],
            [
                'title' => 'Production Database Read-Replica Access for Analytics Team',
                'category' => 'access',
                'amount' => null,
                'summary' => 'Grant time-boxed read-only replica credentials for BI dashboard ETL job.',
                'status' => ApprovalRequest::STATUS_IN_REVIEW,
                'reviewer' => $reviewer,
                'approver' => null,
                'history' => [
                    ['actor' => $maker, 'stage' => 'requester', 'action' => 'submitted', 'comment' => 'Need replica access before Monday reporting cycle.'],
                    ['actor' => $reviewer, 'stage' => 'reviewer', 'action' => 'start_review', 'comment' => 'Checking PII column masking compliance.'],
                ],
            ],
            [
                'title' => 'Enterprise Security Conference Travel & Lodging Reimbursement',
                'category' => 'expense',
                'amount' => '14750000.00',
                'summary' => 'Flight + 3 nights hotel for OWASP AppSec Summit Singapore.',
                'status' => ApprovalRequest::STATUS_SUBMITTED,
                'reviewer' => null,
                'approver' => null,
                'history' => [
                    ['actor' => $maker, 'stage' => 'requester', 'action' => 'submitted', 'comment' => 'Receipts attached in expense folder.'],
                ],
            ],
            [
                'title' => 'Firewall Allowlist Change for Partner SFTP Gateway',
                'category' => 'change',
                'amount' => null,
                'summary' => 'Add partner static CIDR 203.0.113.0/28 to egress settlement gateway.',
                'status' => ApprovalRequest::STATUS_REVISION_REQUESTED,
                'reviewer' => $reviewer,
                'approver' => null,
                'history' => [
                    ['actor' => $maker, 'stage' => 'requester', 'action' => 'submitted', 'comment' => 'Partner onboarding change window.'],
                    ['actor' => $reviewer, 'stage' => 'reviewer', 'action' => 'request_revision', 'comment' => 'Please include rollback plan and partner security contact.'],
                ],
            ],
            [
                'title' => 'Annual Penetration Testing Vendor Engagement (CREST Certified)',
                'category' => 'procurement',
                'amount' => '95000000.00',
                'summary' => 'Annual grey-box API + web pentest for ISO 27001 compliance.',
                'status' => ApprovalRequest::STATUS_APPROVED,
                'reviewer' => $reviewer,
                'approver' => $approver,
                'history' => [
                    ['actor' => $maker, 'stage' => 'requester', 'action' => 'submitted', 'comment' => 'Scope covers Auth, RBAC, and Helpdesk APIs.'],
                    ['actor' => $reviewer, 'stage' => 'reviewer', 'action' => 'forward_to_approver', 'comment' => 'CREST certification and NDA confirmed.'],
                    ['actor' => $approver, 'stage' => 'approver', 'action' => 'approve', 'comment' => 'Approved under 2026 Security Compliance budget.'],
                ],
            ],
            [
                'title' => 'Draft: Hardware Security Keys (YubiKey 5C NFC x 25)',
                'category' => 'procurement',
                'amount' => '22500000.00',
                'summary' => 'FIDO2 hardware tokens for engineering & finance admins.',
                'status' => ApprovalRequest::STATUS_DRAFT,
                'reviewer' => null,
                'approver' => null,
                'history' => [
                    ['actor' => $maker, 'stage' => 'requester', 'action' => 'created', 'comment' => 'Waiting for final vendor quote.'],
                ],
            ],
        ];

        foreach ($samples as $item) {
            $req = new ApprovalRequest(
                $maker,
                $item['title'],
                $item['summary'],
                $item['category'],
                $item['amount'],
            );
            $req->setStatus($item['status']);
            if ($item['reviewer'] instanceof User) {
                $req->setReviewer($item['reviewer']);
            }
            if ($item['approver'] instanceof User) {
                $req->setApprover($item['approver']);
            }
            $this->entityManager->persist($req);

            foreach ($item['history'] as $h) {
                $this->entityManager->persist(new ApprovalHistory($req, $h['actor'], $h['stage'], $h['action'], $h['comment']));
            }
        }

        $this->entityManager->flush();
        $io->success(sprintf('Seeded %d 3-stage approval requests and Maker/Reviewer/Approver actors.', \count($samples)));

        return Command::SUCCESS;
    }

    private function findOrCreateUser(string $email, string $fullName, string $password, ?Role $role): User
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user instanceof User) {
            return $user;
        }

        $user = new User($email);
        $user->setFullName($fullName);
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
        $user->markEmailVerified();
        if ($role instanceof Role) {
            $user->addRole($role);
        }
        $this->entityManager->persist($user);

        return $user;
    }
}
