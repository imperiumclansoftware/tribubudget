<?php

namespace App\Controller;

use App\Api\ApiPresenter;
use App\Api\FamilyLookup;
use App\Dto\CategoryRequest;
use App\Dto\Text;
use App\Entity\Category;
use App\Entity\User;
use App\Money\Month;
use App\Money\Schedules;
use App\Repository\CategoryRepository;
use App\Repository\OperationRepository;
use App\Security\CategoryVoter;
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
 * Categories of income and expenses; the monthly budgets are set on the expense categories. The
 * parents manage the household's and every teenager's, a teenager their own (see CategoryVoter).
 */
#[Route('/api/categories', format: 'json')]
#[IsGranted('ROLE_ACCOUNT_HOLDER', message: 'Seuls les parents et les adolescents ont des catégories.')]
final class CategoryController extends AbstractController
{
    use FamilyScope;

    public function __construct(
        private readonly ApiPresenter $presenter,
        private readonly EntityManagerInterface $em,
        private readonly FamilyLookup $lookup,
    ) {
    }

    /**
     * A teenager's own; for a parent the household's, or a teenager's with ?ownerId. With ?month,
     * what was spent in each one that month, to compare with its budget.
     */
    #[Route('', name: 'api_categories', methods: ['GET'])]
    public function list(
        #[CurrentUser] User $me,
        CategoryRepository $categories,
        OperationRepository $operations,
        Schedules $schedules,
        #[MapQueryParameter] ?int $ownerId = null,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_REGEXP, options: ['regexp' => '/^'.Month::PATTERN.'$/'])] ?string $month = null,
    ): JsonResponse {
        $family = $me->getFamily();
        $owner = $this->lookup->owner($ownerId, $me);
        $list = $categories->ownedBy($family, $owner);
        if (null === $month) {
            return $this->json(array_map($this->presenter->category(...), $list));
        }

        $schedules->catchUp($family);
        $period = Month::parse($month);
        $spent = $operations->spentByCategory($family, $period->start, $period->end(), $owner);

        return $this->json(array_map(
            fn (Category $c) => $this->presenter->category($c) + ['spent' => $spent[$c->getId()] ?? 0],
            $list,
        ));
    }

    #[Route('', name: 'api_categories_create', methods: ['POST'])]
    public function create(#[CurrentUser] User $me, #[MapRequestPayload] CategoryRequest $payload): JsonResponse
    {
        $category = new Category($me->getFamily(), Text::clean($payload->name), $payload->kind, strtolower($payload->color), owner: $this->lookup->owner($payload->ownerId, $me));
        $category->setMonthlyBudget($payload->monthlyBudget);
        $this->em->persist($category);
        $this->em->flush();

        return $this->json($this->presenter->category($category), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_categories_update', requirements: ['id' => Requirement::DIGITS], methods: ['PUT'])]
    public function update(Category $category, #[CurrentUser] User $me, #[MapRequestPayload] CategoryRequest $payload): JsonResponse
    {
        $this->manageable($category, $me);
        $category->edit(Text::clean($payload->name), $payload->kind, strtolower($payload->color));
        $category->setMonthlyBudget($payload->monthlyBudget);
        $this->em->flush();

        return $this->json($this->presenter->category($category));
    }

    /** Its operations are kept, without a category. */
    #[Route('/{id}', name: 'api_categories_delete', requirements: ['id' => Requirement::DIGITS], methods: ['DELETE'])]
    public function delete(Category $category, #[CurrentUser] User $me): Response
    {
        $this->manageable($category, $me);
        $this->em->remove($category);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function manageable(Category $category, User $me): void
    {
        $this->sameFamily($category, $me);
        $this->denyAccessUnlessGranted(CategoryVoter::MANAGE, $category, 'Tu ne peux changer que tes propres catégories.');
    }
}
