<?php

namespace App\Controller;

use App\Api\ApiPresenter;
use App\Api\FamilyLookup;
use App\Dto\RecurringOperationRequest;
use App\Dto\Text;
use App\Entity\Account;
use App\Entity\RecurringOperation;
use App\Entity\User;
use App\Money\Schedules;
use App\Repository\RecurringOperationRepository;
use App\Security\RecurringOperationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Income and expenses at fixed dates (rent, subscriptions, salary). Saving one records right
 * away the dates already passed; deleting one keeps the operations already recorded. A teenager
 * has their own, on their accounts (see RecurringOperationVoter).
 */
#[Route('/api/recurring-operations', format: 'json')]
#[IsGranted('ROLE_ACCOUNT_HOLDER', message: 'Seuls les parents et les adolescents ont des comptes.')]
final class RecurringOperationController extends AbstractController
{
    use FamilyScope;

    public function __construct(
        private readonly ApiPresenter $presenter,
        private readonly EntityManagerInterface $em,
        private readonly FamilyLookup $lookup,
        private readonly Schedules $schedules,
    ) {
    }

    /** A teenager's own; for a parent the household's, or a teenager's with ?ownerId. */
    #[Route('', name: 'api_recurring_operations', methods: ['GET'])]
    public function list(#[CurrentUser] User $me, RecurringOperationRepository $recurring, #[MapQueryParameter] ?int $ownerId = null): JsonResponse
    {
        $this->schedules->catchUp($me->getFamily());

        return $this->json(array_map($this->presented(...), $recurring->ownedBy($me->getFamily(), $this->lookup->owner($ownerId, $me))));
    }

    #[Route('', name: 'api_recurring_operations_create', methods: ['POST'])]
    public function create(#[CurrentUser] User $me, #[MapRequestPayload] RecurringOperationRequest $payload): JsonResponse
    {
        /** @var Account $account validated not null */
        $account = $this->lookup->account($payload->accountId, $me);
        $recurring = new RecurringOperation(
            $account,
            $this->lookup->category($payload->categoryId, $me, $account->getOwner()),
            $payload->signedAmount(),
            Text::clean($payload->label),
            $payload->frequency,
            new \DateTimeImmutable($payload->nextOn),
            null === $payload->endsOn ? null : new \DateTimeImmutable($payload->endsOn),
            $payload->active,
            $me,
        );
        $this->em->persist($recurring);
        $this->em->flush();
        $this->schedules->catchUp($me->getFamily());

        return $this->json($this->presented($recurring), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_recurring_operations_update', requirements: ['id' => Requirement::DIGITS], methods: ['PUT'])]
    public function update(RecurringOperation $recurring, #[CurrentUser] User $me, #[MapRequestPayload] RecurringOperationRequest $payload): JsonResponse
    {
        $this->editable($recurring, $me);
        /** @var Account $account validated not null */
        $account = $this->lookup->account($payload->accountId, $me);
        $recurring->edit(
            $account,
            $this->lookup->category($payload->categoryId, $me, $account->getOwner()),
            $payload->signedAmount(),
            Text::clean($payload->label),
            $payload->frequency,
            new \DateTimeImmutable($payload->nextOn),
            null === $payload->endsOn ? null : new \DateTimeImmutable($payload->endsOn),
            $payload->active,
        );
        $this->em->flush();
        $this->schedules->catchUp($me->getFamily());

        return $this->json($this->presented($recurring));
    }

    #[Route('/{id}', name: 'api_recurring_operations_delete', requirements: ['id' => Requirement::DIGITS], methods: ['DELETE'])]
    public function delete(RecurringOperation $recurring, #[CurrentUser] User $me): Response
    {
        $this->editable($recurring, $me);
        $this->em->remove($recurring);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function editable(RecurringOperation $recurring, User $me): void
    {
        $this->sameFamily($recurring, $me);
        $this->denyAccessUnlessGranted(RecurringOperationVoter::EDIT, $recurring, 'Tu ne peux changer que les opérations récurrentes que tu as créées toi-même.');
    }

    /** @return array<string, mixed> */
    private function presented(RecurringOperation $recurring): array
    {
        return $this->presenter->recurringOperation($recurring, $this->isGranted(RecurringOperationVoter::EDIT, $recurring));
    }
}
