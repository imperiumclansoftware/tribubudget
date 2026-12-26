<?php

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class ForecastTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private string $parent;
    private int $accountId;
    /** @var array<string, array<string, mixed>> categories by name */
    private array $categories;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-10-15 09:00:00');
        $this->parent = $this->registerFamily();
        $this->accountId = $this->firstAccountId($this->parent);
        $this->categories = array_column($this->api('GET', '/api/categories', $this->parent), null, 'name');
    }

    public function testWhatIsLeftOnceTheMonthIsOver(): void
    {
        // Income: the salary already received, and a recurring one still to come
        $this->recurring('Salaires', 'income', 300000, '2026-10-01');
        $this->recurring('Allocations', 'income', 10000, '2026-10-25');
        // The rent is covered by the housing budget, not counted twice
        $this->budget('Logement', 100000);
        $this->recurring('Logement', 'expense', 90000, '2026-10-05');
        // Recurring, no budget
        $this->recurring('Abonnements', 'expense', 1500, '2026-10-20');
        // A budget not reached counts in full, an exceeded one counts what was spent
        $this->budget('Alimentation', 50000);
        $this->expense('Alimentation', 20000);
        $this->budget('Loisirs', 5000);
        $this->expense('Loisirs', 8000);
        // One-off expenses without a budget
        $this->expense('Divers', 2000);
        $this->expense(null, 3000);
        // Pocket money: two weekly payments to come for Léa, one monthly for Hugo
        [$leaId] = $this->addChild($this->parent);
        $this->api('PUT', "/api/children/$leaId/allowance", $this->parent, ['amount' => 500, 'frequency' => 'weekly', 'nextPaymentOn' => '2026-10-21', 'accountId' => $this->accountId]);
        [$hugoId, $hugo] = $this->addTeen($this->parent);
        $this->api('PUT', "/api/teens/$hugoId/allowance", $this->parent, ['amount' => 2000, 'frequency' => 'monthly', 'nextPaymentOn' => '2026-10-30', 'accountId' => $this->accountId]);
        // A transfer to the savings leaves the checking account; left out: what a teenager spends on their own account
        $savingsId = $this->api('POST', '/api/accounts', $this->parent, ['name' => 'Livret A', 'type' => 'savings', 'initialBalance' => 0])['id'];
        $this->api('POST', '/api/transfers', $this->parent, ['fromAccountId' => $this->accountId, 'toAccountId' => $savingsId, 'amount' => 40000, 'date' => '2026-10-10']);
        $hugoAccount = $this->api('GET', "/api/teens/$hugoId", $hugo)['accounts'][0]['id'];
        $this->api('POST', '/api/operations', $hugo, ['accountId' => $hugoAccount, 'type' => 'expense', 'amount' => 999, 'label' => 'Cinéma', 'date' => '2026-10-12']);

        self::assertSame([
            'income' => 310000,
            'transfersIn' => 0,
            'transfersOut' => 40000,
            'recurring' => 1500,
            'budgets' => 100000 + 50000 + 8000,
            'pocketMoney' => 1000 + 2000,
            'maintenance' => 0,
            'other' => 5000,
            'remaining' => 310000 - 40000 - 1500 - 158000 - 3000 - 5000,
        ], $this->api('GET', '/api/dashboard?month=2026-10', $this->parent)['forecast']);
    }

    public function testTheAllowancesFillThePocketMoneyBudget(): void
    {
        $this->budget('Argent de poche', 3000);
        [$leaId] = $this->addChild($this->parent);
        $this->api('PUT', "/api/children/$leaId/allowance", $this->parent, ['amount' => 500, 'frequency' => 'weekly', 'nextPaymentOn' => '2026-10-21']);

        // 1000 to pay, within the 3000 budget
        self::assertSame(3000, $this->api('GET', '/api/dashboard', $this->parent)['forecast']['pocketMoney']);
    }

    public function testSavingsPutAsideByATransferAreBudgeted(): void
    {
        $this->recurring('Salaires', 'income', 300000, '2026-10-01');
        $savings = $this->api('POST', '/api/categories', $this->parent, ['name' => 'Économies', 'kind' => 'expense', 'color' => '#2a9d8f', 'monthlyBudget' => 30000]);
        $savingsAccount = $this->api('POST', '/api/accounts', $this->parent, ['name' => 'Livret A', 'type' => 'savings', 'initialBalance' => 0])['id'];
        $this->api('POST', '/api/transfers', $this->parent, ['fromAccountId' => $this->accountId, 'toAccountId' => $savingsAccount, 'amount' => 35000, 'date' => '2026-10-05', 'categoryId' => $savings['id']]);

        // Above its budget: what was put aside counts
        $forecast = $this->api('GET', '/api/dashboard', $this->parent)['forecast'];
        self::assertSame([35000, 0, 300000 - 35000], [$forecast['budgets'], $forecast['other'], $forecast['remaining']]);
        self::assertSame(0, $forecast['transfersOut']);
    }

    public function testTransfersCountOnTheCheckingAccountsSide(): void
    {
        $savings = $this->account('Livret A', 'savings');
        $joint = $this->account('Compte joint', 'checking');
        [$hugoId] = $this->addTeen($this->parent);
        $hugoAccount = $this->api('GET', "/api/teens/$hugoId", $this->parent)['accounts'][0]['id'];

        $this->transfer($savings, $this->accountId, 20000);
        $this->transfer($this->accountId, $savings, 5000);
        $this->transfer($this->accountId, $hugoAccount, 1000);
        // Changes nothing: from a checking account to another, and between two other accounts
        $this->transfer($this->accountId, $joint, 7000);
        $this->transfer($savings, $this->account('Espèces', 'cash'), 3000);

        $forecast = $this->forecast();
        self::assertSame([0, 20000, 6000, 14000], [$forecast['income'], $forecast['transfersIn'], $forecast['transfersOut'], $forecast['remaining']]);
    }

    public function testOnlyTheCheckingAccountsCount(): void
    {
        $savings = $this->account('Livret A', 'savings');
        $cash = $this->account('Espèces', 'cash');
        $this->recurring('Salaires', 'income', 5000, '2026-10-20', $savings);
        $this->recurring('Abonnements', 'expense', 1500, '2026-10-20', $savings);
        $this->expense('Divers', 2000, $cash);
        [$leaId] = $this->addChild($this->parent);
        $this->api('PUT', "/api/children/$leaId/allowance", $this->parent, ['amount' => 500, 'frequency' => 'weekly', 'nextPaymentOn' => '2026-10-21', 'accountId' => $cash]);

        self::assertSame([0], array_values(array_unique($this->forecast())));
    }

    public function testWhatIsPaidFromAnotherAccountUsesUpTheBudget(): void
    {
        $cash = $this->account('Espèces', 'cash');
        $this->budget('Alimentation', 50000);
        $this->expense('Alimentation', 20000);
        $this->expense('Alimentation', 10000, $cash);

        // 20000 spent from the checking account, and 20000 left to spend
        self::assertSame(40000, $this->forecast()['budgets']);

        // Exceeded in cash: only what the checking account paid
        $this->expense('Alimentation', 45000, $cash);
        self::assertSame(20000, $this->forecast()['budgets']);
    }

    public function testOnlyForTheCurrentMonth(): void
    {
        self::assertNull($this->api('GET', '/api/dashboard?month=2026-09', $this->parent)['forecast']);
        self::assertSame(0, $this->api('GET', '/api/dashboard', $this->parent)['forecast']['remaining']);
    }

    /** @return array<string, int> */
    private function forecast(): array
    {
        return $this->api('GET', '/api/dashboard', $this->parent)['forecast'];
    }

    private function account(string $name, string $type): int
    {
        $account = $this->api('POST', '/api/accounts', $this->parent, ['name' => $name, 'type' => $type, 'initialBalance' => 0]);
        self::assertResponseStatusCodeSame(201);

        return $account['id'];
    }

    private function transfer(int $from, int $to, int $amount): void
    {
        $this->api('POST', '/api/transfers', $this->parent, ['fromAccountId' => $from, 'toAccountId' => $to, 'amount' => $amount, 'date' => '2026-10-10']);
        self::assertResponseStatusCodeSame(201);
    }

    private function recurring(string $category, string $type, int $amount, string $nextOn, ?int $accountId = null): void
    {
        $this->api('POST', '/api/recurring-operations', $this->parent, [
            'accountId' => $accountId ?? $this->accountId, 'categoryId' => $this->categories[$category]['id'], 'type' => $type,
            'amount' => $amount, 'label' => $category, 'frequency' => 'monthly', 'nextOn' => $nextOn,
        ]);
        self::assertResponseStatusCodeSame(201);
    }

    private function budget(string $name, int $amount): void
    {
        $category = $this->categories[$name];
        $this->api('PUT', '/api/categories/'.$category['id'], $this->parent, ['name' => $name, 'kind' => 'expense', 'color' => $category['color'], 'monthlyBudget' => $amount]);
        self::assertResponseIsSuccessful();
    }

    private function expense(?string $category, int $amount, ?int $accountId = null): void
    {
        $this->api('POST', '/api/operations', $this->parent, [
            'accountId' => $accountId ?? $this->accountId, 'categoryId' => null === $category ? null : $this->categories[$category]['id'],
            'type' => 'expense', 'amount' => $amount, 'label' => $category ?? 'Sans catégorie', 'date' => '2026-10-08',
        ]);
        self::assertResponseStatusCodeSame(201);
    }
}
