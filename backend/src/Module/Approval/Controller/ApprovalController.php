<?php

declare(strict_types=1);

namespace App\Module\Approval\Controller;

use App\Core\Storage\StorageService;
use App\Module\Approval\DTO\CreateApprovalRequest;
use App\Module\Approval\DTO\CreateAttachmentCommentRequest;
use App\Module\Approval\DTO\TransitionApprovalRequest;
use App\Module\Approval\Entity\ApprovalAttachment;
use App\Module\Approval\Entity\ApprovalAttachmentComment;
use App\Module\Approval\Entity\ApprovalHistory;
use App\Module\Approval\Entity\ApprovalRequest;
use App\Module\Approval\Security\ApprovalVoter;
use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/v1/approvals')]
final class ApprovalController extends AbstractController
{
    private const array ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly StorageService $storage,
        private readonly ValidatorInterface $validator,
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

    #[Route('/{id}/attachments', name: 'api_v1_approvals_attachment_upload', methods: ['POST'])]
    public function uploadAttachment(
        string $id,
        #[CurrentUser] User $user,
        Request $request,
    ): JsonResponse {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::EDIT_SUBMIT, $approval);

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new BadRequestHttpException('Invalid or missing file upload.');
        }

        $violations = $this->validator->validate($file, [
            new Assert\File(
                maxSize: '10M',
                mimeTypes: array_keys(self::ALLOWED_MIME_EXTENSIONS),
                mimeTypesMessage: 'Unsupported file type. Allowed: JPG, PNG, WEBP, GIF, PDF, TXT, CSV, DOCX, XLSX.',
            ),
        ]);
        if ($violations->count() > 0) {
            throw new BadRequestHttpException((string) $violations->get(0)->getMessage());
        }

        $mime = $file->getMimeType() ?? 'application/octet-stream';
        $ext = self::ALLOWED_MIME_EXTENSIONS[$mime] ?? throw new BadRequestHttpException('Unsupported file type.');
        $size = (int) ($file->getSize() ?: 0);
        $originalName = mb_substr(preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName()) ?: 'document.'.$ext, 0, 200);
        $key = sprintf('approvals/%s/%s.%s', $approval->getId()->toRfc4122(), Uuid::v7()->toRfc4122(), $ext);

        $stream = fopen($file->getPathname(), 'rb');
        if (false === $stream) {
            throw new BadRequestHttpException('Unable to read uploaded file.');
        }

        try {
            $this->storage->writeStream($key, $stream);
        } finally {
            fclose($stream);
        }

        $attachment = new ApprovalAttachment(
            $approval,
            $user,
            $originalName,
            $mime,
            $size,
            $key,
        );
        $this->entityManager->persist($attachment);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('approval.attachment_uploaded', 'approval_request', $approval->getId()->toRfc4122(), 'success', [
            'attachment_id' => $attachment->getId()->toRfc4122(),
            'mime_type' => $mime,
            'size_bytes' => $size,
            'driver' => $this->storage->getDriver(),
        ]);

        return $this->json($this->serializeAttachment($attachment), Response::HTTP_CREATED);
    }

    #[Route('/{id}/attachments/{attachmentId}', name: 'api_v1_approvals_attachment_download', methods: ['GET'])]
    public function downloadAttachment(string $id, string $attachmentId): Response
    {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::VIEW, $approval);

        $attachment = $this->findAttachmentOrFail($approval, $attachmentId);
        if (!$this->storage->fileExists($attachment->getStorageKey())) {
            throw new NotFoundHttpException('Attachment file not found.');
        }

        $stream = $this->storage->readStream($attachment->getStorageKey());
        $isInlinePreviewable = str_starts_with($attachment->getMimeType(), 'image/')
            || 'application/pdf' === $attachment->getMimeType()
            || 'text/plain' === $attachment->getMimeType();
        $disposition = $isInlinePreviewable ? 'inline' : 'attachment';
        $safeFilename = str_replace(['"', '\\', "\r", "\n"], '_', $attachment->getOriginalName());

        return new StreamedResponse(function () use ($stream): void {
            fpassthru($stream);
            if (\is_resource($stream)) {
                fclose($stream);
            }
        }, Response::HTTP_OK, [
            'Content-Type' => $attachment->getMimeType(),
            'Content-Disposition' => sprintf('%s; filename="%s"', $disposition, $safeFilename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    #[Route('/{id}/attachments/{attachmentId}', name: 'api_v1_approvals_attachment_delete', methods: ['DELETE'])]
    public function deleteAttachment(string $id, string $attachmentId): JsonResponse
    {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::EDIT_SUBMIT, $approval);

        $attachment = $this->findAttachmentOrFail($approval, $attachmentId);
        $storageKey = $attachment->getStorageKey();

        $this->entityManager->remove($attachment);
        $this->entityManager->flush();
        $this->storage->delete($storageKey);

        $this->auditLogger->logAudit('approval.attachment_deleted', 'approval_request', $approval->getId()->toRfc4122(), 'success', [
            'attachment_id' => $attachmentId,
        ]);

        return $this->json(['deleted' => true]);
    }

    #[Route('/{id}/attachments/{attachmentId}/comments', name: 'api_v1_approvals_attachment_comment_create', methods: ['POST'])]
    public function addAttachmentComment(
        string $id,
        string $attachmentId,
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateAttachmentCommentRequest $dto,
    ): JsonResponse {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::VIEW, $approval);

        $attachment = $this->findAttachmentOrFail($approval, $attachmentId);
        $parent = null;
        if (null !== $dto->parent_id && '' !== trim($dto->parent_id)) {
            $parent = $this->findCommentOrFail($attachment, $dto->parent_id);
            while (null !== $parent->getParent()) {
                $parent = $parent->getParent();
            }
        }

        $comment = new ApprovalAttachmentComment(
            $attachment,
            $user,
            trim($dto->comment),
            $parent instanceof ApprovalAttachmentComment ? $parent->getAnchorType() : $dto->anchor_type,
            $parent instanceof ApprovalAttachmentComment ? $parent->getPageNumber() : $dto->page_number,
            $parent instanceof ApprovalAttachmentComment ? null : $dto->x,
            $parent instanceof ApprovalAttachmentComment ? null : $dto->y,
            $parent instanceof ApprovalAttachmentComment ? null : $dto->width,
            $parent instanceof ApprovalAttachmentComment ? null : $dto->height,
            $parent instanceof ApprovalAttachmentComment ? null : (null !== $dto->quoted_text && '' !== trim($dto->quoted_text) ? trim($dto->quoted_text) : null),
        );
        if ($parent instanceof ApprovalAttachmentComment) {
            $comment->setParent($parent);
        }

        $this->entityManager->persist($comment);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('approval.attachment_comment_added', 'approval_request', $approval->getId()->toRfc4122(), 'success', [
            'attachment_id' => $attachmentId,
            'comment_id' => $comment->getId()->toRfc4122(),
            'anchor_type' => $dto->anchor_type,
        ]);

        return $this->json($this->serializeComment($comment), Response::HTTP_CREATED);
    }

    #[Route('/{id}/attachments/{attachmentId}/comments/{commentId}/resolve', name: 'api_v1_approvals_attachment_comment_resolve', methods: ['PATCH'])]
    public function toggleResolveAttachmentComment(
        string $id,
        string $attachmentId,
        string $commentId,
    ): JsonResponse {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::VIEW, $approval);

        $attachment = $this->findAttachmentOrFail($approval, $attachmentId);
        $comment = $this->findCommentOrFail($attachment, $commentId);

        $comment->setResolved(!$comment->isResolved());
        $this->entityManager->flush();

        return $this->json($this->serializeComment($comment));
    }

    #[Route('/{id}/attachments/{attachmentId}/comments/{commentId}', name: 'api_v1_approvals_attachment_comment_delete', methods: ['DELETE'])]
    public function deleteAttachmentComment(
        string $id,
        string $attachmentId,
        string $commentId,
        #[CurrentUser] User $user,
    ): JsonResponse {
        $approval = $this->findOrFail($id);
        $this->denyAccessUnlessGranted(ApprovalVoter::VIEW, $approval);

        $attachment = $this->findAttachmentOrFail($approval, $attachmentId);
        $comment = $this->findCommentOrFail($attachment, $commentId);

        $isSuperAdmin = \in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true);
        if (!$isSuperAdmin && !$comment->getAuthor()->getId()->equals($user->getId())) {
            throw $this->createAccessDeniedException('Only the comment author or Super Admin can delete this annotation.');
        }

        $this->entityManager->remove($comment);
        $this->entityManager->flush();

        return $this->json(['deleted' => true]);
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

    private function findAttachmentOrFail(ApprovalRequest $approval, string $attachmentId): ApprovalAttachment
    {
        try {
            $uuid = Uuid::fromString($attachmentId);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Attachment not found.');
        }

        /** @var ApprovalAttachment|null $attachment */
        $attachment = $this->entityManager->getRepository(ApprovalAttachment::class)->findOneBy([
            'id' => $uuid,
            'request' => $approval,
        ]);
        if (!$attachment instanceof ApprovalAttachment) {
            throw new NotFoundHttpException('Attachment not found.');
        }

        return $attachment;
    }

    private function findCommentOrFail(ApprovalAttachment $attachment, string $commentId): ApprovalAttachmentComment
    {
        try {
            $uuid = Uuid::fromString($commentId);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Comment not found.');
        }

        /** @var ApprovalAttachmentComment|null $comment */
        $comment = $this->entityManager->getRepository(ApprovalAttachmentComment::class)->findOneBy([
            'id' => $uuid,
            'attachment' => $attachment,
        ]);
        if (!$comment instanceof ApprovalAttachmentComment) {
            throw new NotFoundHttpException('Comment not found.');
        }

        return $comment;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeComment(ApprovalAttachmentComment $c): array
    {
        $replies = [];
        foreach ($c->getReplies() as $reply) {
            $replies[] = [
                'id' => $reply->getId()->toRfc4122(),
                'comment' => $reply->getComment(),
                'anchor_type' => $reply->getAnchorType(),
                'page_number' => $reply->getPageNumber(),
                'x' => null,
                'y' => null,
                'width' => null,
                'height' => null,
                'quoted_text' => null,
                'resolved' => $reply->isResolved(),
                'author' => $this->serializeUser($reply->getAuthor()),
                'created_at' => $reply->getCreatedAt()->format(\DateTimeInterface::ATOM),
                'replies' => [],
            ];
        }

        return [
            'id' => $c->getId()->toRfc4122(),
            'comment' => $c->getComment(),
            'anchor_type' => $c->getAnchorType(),
            'page_number' => $c->getPageNumber(),
            'x' => $c->getX(),
            'y' => $c->getY(),
            'width' => $c->getWidth(),
            'height' => $c->getHeight(),
            'quoted_text' => $c->getQuotedText(),
            'resolved' => $c->isResolved(),
            'author' => $this->serializeUser($c->getAuthor()),
            'created_at' => $c->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'replies' => $replies,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAttachment(ApprovalAttachment $att): array
    {
        $comments = [];
        foreach ($att->getComments() as $c) {
            if (null === $c->getParent()) {
                $comments[] = $this->serializeComment($c);
            }
        }

        return [
            'id' => $att->getId()->toRfc4122(),
            'original_name' => $att->getOriginalName(),
            'mime_type' => $att->getMimeType(),
            'size_bytes' => $att->getSizeBytes(),
            'created_at' => $att->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'comments' => $comments,
        ];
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

        $attachments = [];
        foreach ($a->getAttachments() as $att) {
            $attachments[] = $this->serializeAttachment($att);
        }

        return [
            ...$this->serializeSummary($a),
            'payload_summary' => $a->getPayloadSummary(),
            'submitted_at' => $a->getSubmittedAt()?->format(\DateTimeInterface::ATOM),
            'reviewed_at' => $a->getReviewedAt()?->format(\DateTimeInterface::ATOM),
            'decided_at' => $a->getDecidedAt()?->format(\DateTimeInterface::ATOM),
            'history' => $history,
            'attachments' => $attachments,
        ];
    }
}
