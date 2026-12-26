import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { rxResource, toSignal } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { apiErrorMessage } from '../../core/api/api-error';
import { Account, AccountType } from '../../core/api/models';
import { BudgetApi } from '../../core/budget-api';
import { ACCOUNT_TYPE_LABELS } from '../../core/labels';
import { centsToInput, parseEuros } from '../../core/money';
import { Categories } from '../../shared/categories';
import { EurosPipe } from '../../shared/euros.pipe';
import { Icon } from '../../shared/icon';
import { Modal } from '../../shared/modal';

/** Accounts of the household and of the teenagers, and categories of the operations. */
@Component({
  selector: 'app-settings-page',
  imports: [ReactiveFormsModule, RouterLink, Modal, Icon, EurosPipe, Categories],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './settings.page.html',
})
export class SettingsPage {
  private readonly api = inject(BudgetApi);
  private readonly fb = inject(NonNullableFormBuilder);

  protected readonly accounts = rxResource({ stream: () => this.api.accounts(true) });
  private readonly members = rxResource({ stream: () => this.api.members() });
  protected readonly teens = computed(() =>
    (this.members.value() ?? []).filter((m) => m.role === 'teen'),
  );
  /** The household's accounts, then each teenager's */
  protected readonly accountGroups = computed(() => {
    const accounts = this.accounts.value() ?? [];
    return [
      {
        title: 'Comptes du foyer',
        ownerId: 0,
        items: accounts.filter((a) => !a.owner),
      },
      ...this.teens().map((teen) => ({
        title: `Comptes de ${teen.displayName}`,
        ownerId: teen.id,
        items: accounts.filter((a) => a.owner?.id === teen.id),
      })),
    ];
  });
  protected readonly categories = rxResource({ stream: () => this.api.categories() });
  protected readonly accountTypes = ACCOUNT_TYPE_LABELS;
  protected readonly accountTypeOptions = Object.entries(ACCOUNT_TYPE_LABELS) as [
    AccountType,
    string,
  ][];
  protected readonly error = signal<string | null>(null);
  protected readonly pending = signal(false);

  // Accounts

  protected readonly editingAccount = signal<Account | 'new' | null>(null);
  protected readonly accountForm = this.fb.group({
    name: ['', Validators.required],
    type: ['checking' as AccountType],
    initialBalance: ['0'],
    minimumBalance: [''],
    /** 0 for the household */
    ownerId: [0],
  });
  protected readonly accountType = toSignal(this.accountForm.controls.type.valueChanges, {
    initialValue: this.accountForm.controls.type.value,
  });

  protected openAccount(account: Account | 'new', ownerId = 0): void {
    this.accountForm.reset(
      account === 'new'
        ? { name: '', type: 'checking', initialBalance: '0', ownerId }
        : {
            name: account.name,
            type: account.type,
            initialBalance: centsToInput(account.initialBalance),
            minimumBalance:
              account.minimumBalance === null ? '' : centsToInput(account.minimumBalance),
            ownerId: account.owner?.id ?? 0,
          },
    );
    this.error.set(null);
    this.editingAccount.set(account);
  }

  protected async saveAccount(): Promise<void> {
    const value = this.accountForm.getRawValue();
    const initialBalance = parseEuros(value.initialBalance || '0');
    const minimumBalance =
      value.type === 'savings' && value.minimumBalance.trim()
        ? parseEuros(value.minimumBalance)
        : null;
    if (this.accountForm.invalid || initialBalance === null) {
      this.error.set('Indiquez un nom et un solde de départ (0 si vous ne savez pas).');
      return;
    }
    if (
      value.type === 'savings' &&
      value.minimumBalance.trim() &&
      (minimumBalance === null || minimumBalance < 0)
    ) {
      this.error.set('Le plancher est un montant positif, ou vide pour aucun.');
      return;
    }
    const editing = this.editingAccount();
    await this.run(async () => {
      await firstValueFrom(
        this.api.saveAccount(editing === 'new' || !editing ? null : editing.id, {
          name: value.name,
          type: value.type,
          initialBalance,
          minimumBalance,
          ownerId: value.ownerId || null,
        }),
      );
      this.editingAccount.set(null);
      this.accounts.reload();
    });
  }

  protected async deleteAccount(account: Account): Promise<void> {
    if (confirm(`Supprimer le compte « ${account.name} » ?`)) {
      await this.run(async () => {
        await firstValueFrom(this.api.deleteAccount(account.id));
        this.editingAccount.set(null);
        this.accounts.reload();
      });
    }
  }

  protected isExisting<T>(value: T | 'new' | null): value is T {
    return value !== null && value !== 'new';
  }

  private async run(action: () => Promise<void>): Promise<void> {
    this.pending.set(true);
    this.error.set(null);
    try {
      await action();
    } catch (e) {
      this.error.set(apiErrorMessage(e));
    } finally {
      this.pending.set(false);
    }
  }
}
