<?php

declare(strict_types=1);

namespace App\Module\Approval\Controller;

use App\Module\Approval\DTO\CreateApprovalRequest;
use App\Module\Approval\DTO\TransitionApprovalRequest;
use App\Module\Approval\Entity\ApprovalHistory;
use App\Module\Approval\Entity\ApprovalRequest;
use App\Module\Approval\Security\ApprovalVoter;
use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

#[Route('/api/v1/approvals')]
final class ApprovalController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[Route('', name: 'api_v1_approvals_list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $status = trim((string) $request->query->get('status', ''));
        $category = trim((string) $request->query->get('category', ''));
        $q = trim((string) $request->query->get('q', ''));

        $canReadAll = \in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true)
            || \in_array('approvals:read_all', $user->getPermissionCodes(), true);

        $qb = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(ApprovalRequest::class, 'a')
            ->orderBy('a.createdAt', 'DESC');

        if (!$canReadAll) {
            $qb->andWhere('a.requester = :requester')->setParameter('requester', $user->getId());
        }

        if ('' !== $status) {
            $qb->andWhere('a.status = :status')->setParameter('status', $status);
        }

        if ('' !== $category) {
            $qb->andWhere('a.category = :category')->setParameter('category', $category);
        }

        if ('' !== $q) {
            $qb->andWhere('(LOWER(a.title) LIKE :q OR LOWER(a.requestNumber) LIKE :q)')
                ->setParameter('q', '%'.strtolower($q).'%');
        }

        $countQb = clone $qb;
        $total = (int) $countQb->select('COUNT(a.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();

        /** @var list<ApprovalRequest> $items */
        $items = $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $this->json([
            'items' => array_map(fn (ApprovalRequest $a): array => $this->serializeSummary($a), $items),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $limit)),
            ],
        ]);
    }

    #[Route('', name: 'api_v1_approvals_create', methods: ['POST'])]
    public function create(
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateApprovalRequest $dto,
    ): JsonResponse {
        $amount = null !== $dto->amount && '' !== trim($dto->amount) ? number_format((float) $dto->amount, 2, '.', '') : null;

        $approval = new ApprovalRequest(
            $user,
            trim($dto->title),
            trim($dto->payload_summary),
            $dto->category,
            $amount,
            $dto->currency,
        );

        $this->entityManager->persist($approval);

        if ($dto->submit) {
            $approval->setStatus(ApprovalRequest::STATUS_SUBMITTED);
            $this->entityManager->persist(new ApprovalHistory($approval, $user, 'requester', 'submitted', 'Initial submission'));
        } else {
            $this->entityManager->persist(new ApprovalHistory($approval, $user, 'requester', 'created', 'Saved as draft'));
        }

        $this->entityManager->flush();

        $this->auditLogger->logAudit('approval.created', 'approval_request', $approval->getId()->toRfc4122(), 'success', [
            'request_number' => $approval->getRequestNumber(),
            'status' => $approval->getStatus(),
        ]);

        return $this->json($this->serializeDetail($approval), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_v1_approvals_detail', methods: ['GET'])]
    public function detail(string $id): JsonResponse
    {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::VIEW, $approval);

        return $this->json($this->serializeDetail($approval));
    }

    #[Route('/{id}', name: 'api_v1_approvals_update', methods: ['PATCH'])]
    public function update(
        string $id,
        #[MapRequestPayload] CreateApprovalRequest $dto,
    ): JsonResponse {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::EDIT_SUBMIT, $approval);

        $approval->setTitle(trim($dto->title));
        $approval->setPayloadSummary(trim($dto->payload_summary));
        $approval->setCategory($dto->category);
        $approval->setAmount(null !== $dto->amount && '' !== trim($dto->amount) ? number_format((float) $dto->amount, 2, '.', '') : null);
        $approval->setCurrency($dto->currency);

        $this->entityManager->flush();

        $this->auditLogger->logAudit('approval.updated', 'approval_request', $approval->getId()->toRfc4122(), 'success');

        return $this->json($this->serializeDetail($approval));
    }

    #[Route('/{id}/transition', name: 'api_v1_approvals_transition', methods: ['POST'])]
    public function transition(
        string $id,
        #[CurrentUser] User $user,
        #[MapRequestPayload] TransitionApprovalRequest $dto,
    ): JsonResponse {
        $approval = $this->findOrFail($id);
        $comment = null !== $dto->comment && '' !== trim($dto->comment) ? trim($dto->comment) : null;
        $currentStatus = $approval->getStatus();

        switch ($dto->action) {
            case 'submit':
            case 'resubmit':
                $this->denyAccessUnlessGranted(ApprovalVoter::EDIT_SUBMIT, $approval);
                if (!\in_array($currentStatus, [ApprovalRequest::STATUS_DRAFT, ApprovalRequest::STATUS_REVISION_REQUESTED], true)) {
                    throw new BadRequestHttpException('Request cannot be submitted from status '.$currentStatus);
                }
                $approval->setStatus(ApprovalRequest::STATUS_SUBMITTED);
                $stage = 'requester';
                break;

            case 'start_review':
                $this->denyAccessUnlessGranted(ApprovalVoter::REVIEW, $approval);
                if (ApprovalRequest::STATUS_SUBMITTED !== $currentStatus) {
                    throw new BadRequestHttpException('Only submitted requests can enter review.');
                }
                $approval->setReviewer($user);
                $approval->setStatus(ApprovalRequest::STATUS_IN_REVIEW);
                $stage = 'reviewer';
                break;

            case 'forward_to_approver':
                $this->denyAccessUnlessGranted(ApprovalVoter::REVIEW, $approval);
                if (!\in_array($currentStatus, [ApprovalRequest::STATUS_SUBMITTED, ApprovalRequest::STATUS_IN_REVIEW], true)) {
                    throw new BadRequestHttpException('Request must be submitted or in review to forward.');
                }
                $approval->setReviewer($user);
                $approval->setStatus(ApprovalRequest::STATUS_PENDING_APPROVAL);
                $stage = 'reviewer';
                break;

            case 'request_revision':
                $this->denyAccessUnlessGranted(ApprovalVoter::REVIEW, $approval);
                if (!\in_array($currentStatus, [ApprovalRequest::STATUS_SUBMITTED, ApprovalRequest::STATUS_IN_REVIEW], true)) {
                    throw new BadRequestHttpException('Only submitted or in-review requests can be returned for revision.');
                }
                $approval->setReviewer($user);
                $approval->setStatus(ApprovalRequest::STATUS_REVISION_REQUESTED);
                $stage = 'reviewer';
                break;

            case 'approve':
                $this->denyAccessUnlessGranted(ApprovalVoter::APPROVE, $approval);
                if (ApprovalRequest::STATUS_PENDING_APPROVAL !== $currentStatus) {
                    throw new BadRequestHttpException('Request must pass Stage 2 review (pending_approval) before final approval.');
                }
                $approval->setApprover($user);
                $approval->setStatus(ApprovalRequest::STATUS_APPROVED);
                $stage = 'approver';
                break;

            case 'reject':
                if (\in_array($currentStatus, [ApprovalRequest::STATUS_SUBMITTED, ApprovalRequest::STATUS_IN_REVIEW], true)) {
                    $this->denyAccessUnlessGranted(ApprovalVoter::REVIEW, $approval);
                    $approval->setReviewer($user);
                    $stage = 'reviewer';
                } elseif (ApprovalRequest::STATUS_PENDING_APPROVAL === $currentStatus) {
                    $this->denyAccessUnlessGranted(ApprovalVoter::APPROVE, $approval);
                    $approval->setApprover($user);
                    $stage = 'approver';
                } else {
                    throw new BadRequestHttpException('Request cannot be rejected from status '.$currentStatus);
                }
                $approval->setStatus(ApprovalRequest::STATUS_REJECTED);
                break;

            default:
                throw new BadRequestHttpException('Unsupported transition action.');
        }

        $this->entityManager->persist(new ApprovalHistory($approval, $user, $stage, $dto->action, $comment));
        $this->entityManager->flush();

        $this->auditLogger->logAudit('approval.transition', 'approval_request', $approval->getId()->toRfc4122(), 'success', [
            'action' => $dto->action,
            'stage' => $stage,
            'new_status' => $approval->getStatus(),
        ]);

        return $this->json($this->serializeDetail($approval));
    }

    private function findOrFail(string $id): ApprovalRequest
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Approval request not found.');
        }

        /** @var ApprovalRequest|null $approval */
        $approval = $this->entityManager->getRepository(ApprovalRequest::class)->find($uuid);
        if (!$approval instanceof ApprovalRequest) {
            throw new NotFoundHttpException('Approval request not found.');
        }

        return $approval;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUser(?User $u): ?array
    {
        return $u instanceof User ? [
            'id' => $u->getId()->toRfc4122(),
            'email' => $u->getEmail(),
            'full_name' => $u->getFullName(),
        ] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSummary(ApprovalRequest $a): array
    {
        return [
            'id' => $a->getId()->toRfc4122(),
            'request_number' => $a->getRequestNumber(),
            'title' => $a->getTitle(),
            'category' => $a->getCategory(),
            'amount' => $a->getAmount(),
            'currency' => $a->getCurrency(),
            'status' => $a->getStatus(),
            'requester' => $this->serializeUser($a->getRequester()),
            'reviewer' => $this->serializeUser($a->getReviewer()),
            'approver' => $this->serializeUser($a->getApprover()),
            'created_at' => $a->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $a->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDetail(ApprovalRequest $a): array
    {
        $history = [];
        foreach ($a->getHistory() as $h) {
            $history[] = [
                'id' => $h->getId()->toRfc4122(),
                'stage' => $h->getStage(),
                'action' => $h->getAction(),
                'comment' => $h->getComment(),
                'actor' => $this->serializeUser($h->getActor()),
                'created_at' => $h->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ];
        }

        return [
            ...$this->serializeSummary($a),
            'payload_summary' => $a->getPayloadSummary(),
            'submitted_at' => $a->getSubmittedAt()?->format(\DateTimeInterface::ATOM),
            'reviewed_at' => $a->getReviewedAt()?->format(\DateTimeInterface::ATOM),
            'decided_at' => $a->getDecidedAt()?->format(\DateTimeInterface::ATOM),
            'history' => $history,
        ];
    }
}
