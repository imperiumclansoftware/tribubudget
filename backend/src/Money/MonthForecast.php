<?php

namespace App\Money;

use App\Entity\Account;
use App\Entity\Category;
use App\Entity\Family;
use App\Entity\Operation;
use App\Enum\AccountType;
use App\Enum\CategoryKind;
use App\Repository\AllowanceRepository;
use App\Repository\CategoryRepository;
use App\Repository\MaintenanceRepository;
use App\Repository\OperationRepository;
use App\Repository\RecurringOperationRepository;

/**
 * What the household's checking accounts should have left at the end of the month: the income of
 * the month (already received, plus the recurring income still to come) and the transfers received,
 * minus the expenses and the transfers sent.
 *
 * Only the checking accounts of the household count: what is received or spent on the savings, cash
 * and teenagers' accounts stays out, but a transfer between one of them and a checking account
 * counts on the checking account's side. A transfer between two checking accounts changes nothing.
 *
 * Every expense category counts what was already spent in it plus its recurring operations still
 * to come; a category with a budget also counts what is left of its budget, which covers its
 * recurring operations (a rent in a budgeted "Housing" is not counted twice). A budget is used up
 * by the spending of every household account: what was paid in cash is not to be paid again. The
 * pocket money category also counts the allowances still to pay. A transfer given a category
 * (savings…) counts in that category like an expense, not among the transfers sent. The vehicle
 * maintenance still to do by the end of the month, overdue included, counts its own budget.
 */
final class MonthForecast
{
    public function __construct(
        private readonly OperationRepository $operations,
        private readonly RecurringOperationRepository $recurring,
        private readonly AllowanceRepository $allowances,
        private readonly CategoryRepository $categories,
        private readonly MaintenanceRepository $maintenances,
    ) {
    }

    /**
     * Once the schedules have caught up (Schedules), whatever falls due from now on is still to come.
     *
     * @return array{income: int, transfersIn: int, transfersOut: int, recurring: int, budgets: int, pocketMoney: int, maintenance: int, other: int, remaining: int} expenses as positive amounts
     */
    public function forecast(Family $family, Month $month): array
    {
        $end = $month->end();
        $income = 0;
        $transfersIn = 0;
        $transfersOut = 0;
        // Expenses by category id, '' without one
        /** @var array<int|string, ?Category> $categories */
        $categories = [];
        /** @var array<int|string, int> $spent from the checking accounts, recurring operations included */
        $spent = [];
        /** @var array<int|string, int> $recurringSpent the recurring part of $spent */
        $recurringSpent = [];
        /** @var array<int|string, int> $elsewhere from the other household accounts */
        $elsewhere = [];
        // A budget counts even when nothing was spent yet
        foreach ($this->categories->forFamily($family) as $category) {
            if (null !== $category->getMonthlyBudget() || Category::POCKET_MONEY === $category->getCode()) {
                $categories[$category->getId() ?? ''] = $category;
            }
        }

        foreach ($this->operations->between($family, $month->start, $end) as $operation) {
            $checking = self::isChecking($operation->getAccount());
            // Without a category, a transfer is neither an income nor an expense
            if (null !== $operation->getTransfer() && null === $operation->getCategory()) {
                if ($checking && !self::isBetweenCheckingAccounts($operation)) {
                    $transfersIn += max(0, $operation->getAmount());
                    $transfersOut += max(0, -$operation->getAmount());
                }
                continue;
            }
            if (self::isIncome($operation->getCategory(), $operation->getAmount())) {
                $income += $checking ? $operation->getAmount() : 0;
                continue;
            }
            // Net spending: a refund in an expense category lowers it
            $key = $operation->getCategory()?->getId() ?? '';
            $categories[$key] = $operation->getCategory();
            if (!$checking) {
                $elsewhere[$key] = ($elsewhere[$key] ?? 0) - $operation->getAmount();
                continue;
            }
            $spent[$key] = ($spent[$key] ?? 0) - $operation->getAmount();
            if (null !== $operation->getRecurring()) {
                $recurringSpent[$key] = ($recurringSpent[$key] ?? 0) - $operation->getAmount();
            }
        }

        foreach ($this->recurring->forFamily($family) as $recurring) {
            $amount = $recurring->getAmount() * \count($recurring->datesBefore($end));
            $checking = self::isChecking($recurring->getAccount());
            if (self::isIncome($recurring->getCategory(), $recurring->getAmount())) {
                $income += $checking ? $amount : 0;
                continue;
            }
            $key = $recurring->getCategory()?->getId() ?? '';
            $categories[$key] = $recurring->getCategory();
            if (!$checking) {
                $elsewhere[$key] = ($elsewhere[$key] ?? 0) - $amount;
            } else {
                $spent[$key] = ($spent[$key] ?? 0) - $amount;
                $recurringSpent[$key] = ($recurringSpent[$key] ?? 0) - $amount;
            }
        }

        // The allowances still to pay; a teenager's are reduced by the advance they repay. Without
        // an account, only the child is credited: no operation will be recorded.
        $allowances = 0;
        $allowancesElsewhere = 0;
        foreach ($this->allowances->forFamily($family) as $allowance) {
            $due = $allowance->getAmount() * \count($allowance->datesBefore($end));
            $member = $allowance->getChild();
            $toPay = $member->isTeen() ? $due - min($member->getAdvanceOwed(), $due) : $due;
            $account = $allowance->getAccount();
            if (null === $account) {
                continue;
            }
            if (self::isChecking($account)) {
                $allowances += $toPay;
            } else {
                $allowancesElsewhere += $toPay;
            }
        }

        $maintenance = array_sum(array_map(static fn ($m) => $m->getBudget(), $this->maintenances->dueBefore($family, $end)));
        $forecast = ['income' => $income, 'transfersIn' => $transfersIn, 'transfersOut' => $transfersOut, 'recurring' => 0, 'budgets' => 0, 'pocketMoney' => $allowances, 'maintenance' => $maintenance, 'other' => 0];
        foreach ($categories as $key => $category) {
            $paid = $spent[$key] ?? 0;
            $paidElsewhere = $elsewhere[$key] ?? 0;
            $budget = $category?->getMonthlyBudget();
            if (Category::POCKET_MONEY === $category?->getCode()) {
                $forecast['pocketMoney'] = self::budgeted($budget ?? 0, $paid + $allowances, $paidElsewhere + $allowancesElsewhere);
            } elseif (null !== $budget) {
                $forecast['budgets'] += self::budgeted($budget, $paid, $paidElsewhere);
            } else {
                $forecast['recurring'] += $recurringSpent[$key] ?? 0;
                $forecast['other'] += $paid - ($recurringSpent[$key] ?? 0);
            }
        }

        return $forecast + ['remaining' => $income + $transfersIn - $transfersOut - $forecast['recurring'] - $forecast['budgets'] - $forecast['pocketMoney'] - $forecast['maintenance'] - $forecast['other']];
    }

    /** What was spent from the checking accounts, plus what is left of the budget */
    private static function budgeted(int $budget, int $spent, int $elsewhere): int
    {
        return $spent + max(0, $budget - $spent - $elsewhere);
    }

    private static function isChecking(Account $account): bool
    {
        return $account->isHousehold() && AccountType::Checking === $account->getType();
    }

    private static function isBetweenCheckingAccounts(Operation $operation): bool
    {
        $transfer = $operation->getTransfer();

        return null !== $transfer && self::isChecking($transfer->getFrom()) && self::isChecking($transfer->getTo());
    }

    /** An income category, or money coming in without a category */
    private static function isIncome(?Category $category, int $amount): bool
    {
        return null === $category ? $amount > 0 : CategoryKind::Income === $category->getKind();
    }
}
