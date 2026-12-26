<?php

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** The categories, budgets, projects and recurring operations of a teenager, on their accounts only. */
final class TeenBudgetTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private string $parent;
    private int $householdId;
    private int $hugoId;
    private string $hugo;
    private int $checkingId;
    private int $savingsId;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-10-28 09:00:00');
        $this->parent = $this->registerFamily();
        $this->householdId = $this->firstAccountId($this->parent);
        [$this->hugoId, $this->hugo] = $this->addTeen($this->parent);
        $accounts = array_column($this->api('GET', '/api/teens/'.$this->hugoId, $this->hugo)['accounts'], 'id', 'type');
        $this->checkingId = $accounts['checking'];
        $this->savingsId = $accounts['savings'];
    }

    public function testATeenagerHasTheirOwnCategoriesApartFromTheHousehold(): void
    {
        $own = $this->categories($this->hugo);
        $household = $this->categories($this->parent);
        self::assertArrayHasKey('Sorties', $own);
        self::assertArrayNotHasKey('Logement', $own);
        self::assertArrayNotHasKey('Sorties', $household);
        self::assertEquals($own, $this->categories($this->parent, '?ownerId='.$this->hugoId));
        // Whatever they ask for
        [$zoeId, $zoe] = $this->addTeen($this->parent, 'zoe', 'Zebre-orange-du-lundi');
        self::assertEquals($own, $this->categories($this->hugo, '?ownerId='.$zoeId));

        $created = $this->api('POST', '/api/categories', $this->hugo, $this->category('Concerts', 3000) + ['ownerId' => $zoeId]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame($created['id'], $this->categories($this->hugo)['Concerts']['id']);
        self::assertArrayNotHasKey('Concerts', $this->categories($zoe));

        // Neither the household's nor a sibling's
        foreach ([$household['Loisirs']['id'], $this->categories($zoe)['Sorties']['id']] as $id) {
            $this->api('PUT', "/api/categories/$id", $this->hugo, $this->category('Piraté', 1));
            self::assertResponseStatusCodeSame(403);
            $this->api('DELETE', "/api/categories/$id", $this->hugo);
            self::assertResponseStatusCodeSame(403);
            $this->api('POST', '/api/operations', $this->hugo, $this->expense($this->checkingId, 100, $id));
            self::assertResponseStatusCodeSame(422);
            $this->api('GET', "/api/operations?categoryId=$id", $this->hugo);
            self::assertResponseStatusCodeSame(422);
        }

        // The parents help
        $this->api('POST', '/api/categories', $this->parent, $this->category('Permis', 5000) + ['ownerId' => $this->hugoId]);
        self::assertResponseStatusCodeSame(201);
        self::assertArrayHasKey('Permis', $this->categories($this->hugo));
    }

    public function testTheirBudgetsCountTheirAccountsOnly(): void
    {
        $outings = $this->categories($this->hugo)['Sorties'];
        $this->api('PUT', '/api/categories/'.$outings['id'], $this->hugo, $this->category('Sorties', 4000));
        self::assertResponseIsSuccessful();
        $expense = $this->api('POST', '/api/operations', $this->hugo, $this->expense($this->checkingId, 1500, $outings['id']));
        self::assertResponseStatusCodeSame(201);

        $month = $this->categories($this->hugo, '?month=2026-10')['Sorties'];
        self::assertSame([4000, 1500], [$month['monthlyBudget'], $month['spent']]);
        self::assertSame(0, $this->categories($this->hugo, '?month=2026-09')['Sorties']['spent']);
        self::assertSame([$expense['id']], array_column($this->api('GET', '/api/operations?month=2026-10&categoryId='.$outings['id'], $this->hugo), 'id'));

        // Nothing of it in the household's budget, forecast included
        $dashboard = $this->api('GET', '/api/dashboard?month=2026-10', $this->parent);
        self::assertSame([[], 0, 0], [$dashboard['categories'], $dashboard['forecast']['budgets'], $dashboard['forecast']['remaining']]);
        // And the household's operations do not take a teenager's category
        $this->api('POST', '/api/operations', $this->parent, $this->expense($this->householdId, 100, $outings['id']));
        self::assertResponseStatusCodeSame(422);

        // Reimbursed by the parents: the expense leaves the budget
        $request = $this->api('POST', '/api/requests/reimbursement', $this->hugo, ['operationId' => $expense['id']]);
        $this->api('POST', '/api/requests/'.$request['id'].'/approve', $this->parent, ['accountId' => $this->householdId]);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->categories($this->hugo, '?month=2026-10')['Sorties']['spent']);
    }

    public function testTheMoneyTheySaveCountsInTheirOwnBudget(): void
    {
        $savings = $this->api('POST', '/api/categories', $this->hugo, $this->category('Économies', 3000));
        $this->api('POST', '/api/transfers', $this->hugo, ['fromAccountId' => $this->checkingId, 'toAccountId' => $this->savingsId, 'amount' => 2000, 'date' => '2026-10-05', 'categoryId' => $savings['id']]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(2000, $this->categories($this->hugo, '?month=2026-10')['Économies']['spent']);

        // Money out of the household does not count in it
        $this->api('POST', '/api/transfers', $this->parent, ['fromAccountId' => $this->householdId, 'toAccountId' => $this->checkingId, 'amount' => 2000, 'date' => '2026-10-05', 'categoryId' => $savings['id']]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheirProjectsAreFundedByTheirSavings(): void
    {
        $this->api('POST', '/api/operations', $this->parent, ['accountId' => $this->savingsId, 'type' => 'income', 'amount' => 10000, 'label' => 'Anniversaire', 'date' => '2026-10-02']);
        $this->api('POST', '/api/projects', $this->hugo, ['accountId' => $this->savingsId, 'name' => 'Skate', 'target' => 8000]);
        self::assertResponseStatusCodeSame(201);

        $projects = $this->api('GET', '/api/projects', $this->hugo);
        [$account] = $projects['accounts'];
        [$skate] = $account['projects'];
        self::assertSame([$this->savingsId, 8000, true], [$account['id'], $skate['allocated'], $skate['fundable']]);
        self::assertEquals($projects, $this->api('GET', '/api/projects?ownerId='.$this->hugoId, $this->parent));
        // Apart from the household's
        self::assertSame([], $this->api('GET', '/api/projects', $this->parent)['accounts']);
        self::assertSame([], $this->api('GET', '/api/dashboard', $this->parent)['fundableProjects']);

        $category = $this->categories($this->hugo)['Jeux et loisirs']['id'];
        $this->api('POST', '/api/projects/'.$skate['id'].'/achieve', $this->hugo, ['recordWithdrawal' => true, 'categoryId' => $category]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['Skate'], array_column($this->api('GET', '/api/projects', $this->hugo)['achieved'], 'name'));
        self::assertSame([], $this->api('GET', '/api/projects', $this->parent)['achieved']);
        self::assertSame(8000, $this->categories($this->hugo, '?month=2026-10')['Jeux et loisirs']['spent']);
    }

    public function testATeenagerHasNoHandOnTheOtherProjects(): void
    {
        $livret = $this->api('POST', '/api/accounts', $this->parent, ['name' => 'Livret A', 'type' => 'savings', 'initialBalance' => 0])['id'];
        $this->api('POST', '/api/projects', $this->parent, ['accountId' => $livret, 'name' => 'Vacances', 'target' => 100000]);
        $holidays = $this->api('GET', '/api/projects', $this->parent)['accounts'][0]['projects'][0]['id'];

        $this->api('POST', '/api/projects', $this->hugo, ['accountId' => $livret, 'name' => 'Skate', 'target' => 8000]);
        self::assertResponseStatusCodeSame(422);
        $this->api('PUT', '/api/projects/priorities', $this->hugo, ['accountId' => $livret, 'projectIds' => [$holidays]]);
        self::assertResponseStatusCodeSame(422);
        $this->api('PUT', "/api/projects/$holidays", $this->hugo, ['accountId' => $this->savingsId, 'name' => 'Skate', 'target' => 8000]);
        self::assertResponseStatusCodeSame(403);
        $this->api('POST', "/api/projects/$holidays/achieve", $this->hugo, ['recordWithdrawal' => false]);
        self::assertResponseStatusCodeSame(403);
        $this->api('DELETE', "/api/projects/$holidays", $this->hugo);
        self::assertResponseStatusCodeSame(403);
        // Nor does a parent move it to a teenager's savings
        $this->api('PUT', "/api/projects/$holidays", $this->parent, ['accountId' => $this->savingsId, 'name' => 'Vacances', 'target' => 100000]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheirRecurringOperationsAreRecordedOnTheirAccounts(): void
    {
        $subscriptions = $this->categories($this->hugo)['Abonnements']['id'];
        $music = $this->api('POST', '/api/recurring-operations', $this->hugo, $this->recurring($this->checkingId, 'Musique', '2026-10-10') + ['categoryId' => $subscriptions]);
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($music['editable']);

        // Recorded, theirs to change; and kept out of the household
        [$operation] = $this->api('GET', '/api/operations?month=2026-10', $this->hugo);
        self::assertSame(['Musique', $subscriptions, 'Hugo', true], [$operation['label'], $operation['categoryId'], $operation['createdBy'], $operation['editable']]);
        self::assertSame([], $this->api('GET', '/api/recurring-operations', $this->parent));
        $dashboard = $this->api('GET', '/api/dashboard', $this->parent);
        self::assertSame([[], 0], [$dashboard['upcoming'], $dashboard['forecast']['remaining']]);
        self::assertSame([$music['id']], array_column($this->api('GET', '/api/recurring-operations?ownerId='.$this->hugoId, $this->parent), 'id'));

        // Not what the parents set up on their account, nor on the household's
        $phone = $this->api('POST', '/api/recurring-operations', $this->parent, $this->recurring($this->checkingId, 'Téléphone', '2026-11-10'));
        $rent = $this->api('POST', '/api/recurring-operations', $this->parent, $this->recurring($this->householdId, 'Loyer', '2026-11-10'));
        self::assertSame(['Musique' => true, 'Téléphone' => false], array_column($this->api('GET', '/api/recurring-operations', $this->hugo), 'editable', 'label'));
        foreach ([$phone['id'], $rent['id']] as $id) {
            $this->api('DELETE', "/api/recurring-operations/$id", $this->hugo);
            self::assertResponseStatusCodeSame(403);
        }
        $this->api('POST', '/api/recurring-operations', $this->hugo, $this->recurring($this->householdId, 'x', '2026-11-10'));
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheAllowanceComesInItsOwnCategory(): void
    {
        $this->api('PUT', '/api/teens/'.$this->hugoId.'/allowance', $this->parent, ['amount' => 2000, 'frequency' => 'monthly', 'nextPaymentOn' => '2026-10-28', 'accountId' => $this->householdId]);

        [$received] = $this->api('GET', '/api/operations?month=2026-10', $this->hugo);
        self::assertSame($this->categories($this->hugo)['Argent de poche']['id'], $received['categoryId']);
        [$paid] = $this->api('GET', '/api/operations?month=2026-10', $this->parent);
        self::assertSame($this->categories($this->parent)['Argent de poche']['id'], $paid['categoryId']);
    }

    public function testAnAccountChangingHandsTakesTheCategoriesOfItsNewHolder(): void
    {
        $own = $this->categories($this->hugo);
        foreach (['Vêtements', 'Sorties'] as $name) {
            $this->api('POST', '/api/operations', $this->hugo, ['label' => $name] + $this->expense($this->checkingId, 100, $own[$name]['id']));
        }
        $this->api('POST', '/api/projects', $this->hugo, ['accountId' => $this->savingsId, 'name' => 'Skate', 'target' => 8000]);
        $this->api('POST', '/api/operations', $this->hugo, $this->expense($this->savingsId, 100, null));

        $this->api('DELETE', '/api/members/'.$this->hugoId, $this->parent);
        self::assertResponseStatusCodeSame(204);

        $categories = $this->categories($this->parent);
        self::assertArrayNotHasKey('Sorties', $categories);
        $operations = array_column($this->api('GET', '/api/operations?month=2026-10', $this->parent), 'categoryId', 'label');
        self::assertSame([$categories['Vêtements']['id'], null], [$operations['Vêtements'], $operations['Sorties']]);
        // Their projects do not become the household's
        self::assertSame([], $this->api('GET', '/api/projects', $this->parent)['accounts'][0]['projects']);
    }

    /** @return array<string, array<string, mixed>> by name */
    private function categories(string $token, string $query = ''): array
    {
        return array_column($this->api('GET', '/api/categories'.$query, $token), null, 'name');
    }

    /** @return array<string, mixed> */
    private function category(string $name, int $budget): array
    {
        return ['name' => $name, 'kind' => 'expense', 'color' => '#2a9d8f', 'monthlyBudget' => $budget];
    }

    /** @return array<string, mixed> */
    private function expense(int $accountId, int $amount, ?int $categoryId): array
    {
        return ['accountId' => $accountId, 'type' => 'expense', 'amount' => $amount, 'label' => 'Cinéma', 'date' => '2026-10-12', 'categoryId' => $categoryId];
    }

    /** @return array<string, mixed> */
    private function recurring(int $accountId, string $label, string $nextOn): array
    {
        return ['accountId' => $accountId, 'type' => 'expense', 'amount' => 500, 'label' => $label, 'frequency' => 'monthly', 'nextOn' => $nextOn];
    }
}
