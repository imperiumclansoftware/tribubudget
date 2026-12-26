import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  input,
  output,
  signal,
} from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { apiErrorMessage } from '../core/api/api-error';
import { Category, CategoryKind } from '../core/api/models';
import { AuthService } from '../core/auth/auth.service';
import { BudgetApi } from '../core/budget-api';
import { Icon } from './icon';
import { Modal } from './modal';

/** The expense and income categories, of the household or of a teenager, to add, rename or delete. */
@Component({
  selector: 'app-categories',
  imports: [ReactiveFormsModule, Icon, Modal],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './categories.html',
})
export class Categories {
  private readonly api = inject(BudgetApi);
  protected readonly auth = inject(AuthService);

  readonly categories = input.required<Category[]>();
  /** The teenager they belong to; none for the household */
  readonly ownerId = input<number>();
  /** After a change: the categories are to be reloaded */
  readonly changed = output();

  protected readonly groups = computed(() => [
    {
      title: 'Catégories de dépenses',
      kind: 'expense' as const,
      items: this.categories().filter((c) => c.kind === 'expense'),
    },
    {
      title: 'Catégories de revenus',
      kind: 'income' as const,
      items: this.categories().filter((c) => c.kind === 'income'),
    },
  ]);
  protected readonly error = signal<string | null>(null);
  protected readonly pending = signal(false);
  protected readonly editing = signal<Category | 'new' | null>(null);
  protected readonly form = inject(NonNullableFormBuilder).group({
    name: ['', Validators.required],
    kind: ['expense' as CategoryKind],
    color: ['#5b8e7d'],
  });

  protected open(category: Category | 'new', kind: CategoryKind = 'expense'): void {
    this.form.reset(
      category === 'new'
        ? { name: '', kind, color: '#5b8e7d' }
        : { name: category.name, kind: category.kind, color: category.color },
    );
    this.error.set(null);
    this.editing.set(category);
  }

  protected close(): void {
    this.editing.set(null);
    this.error.set(null);
  }

  protected async save(): Promise<void> {
    if (this.form.invalid) {
      this.error.set(
        this.auth.isTeen() ? 'Donne un nom à la catégorie.' : 'Donnez un nom à la catégorie.',
      );
      return;
    }
    const editing = this.editing();
    const existing = this.isExisting(editing) ? editing : null;
    await this.run(() =>
      firstValueFrom(
        this.api.saveCategory(existing?.id ?? null, {
          ...this.form.getRawValue(),
          monthlyBudget: existing?.monthlyBudget ?? null,
          ownerId: this.ownerId() ?? null,
        }),
      ),
    );
  }

  protected async remove(category: Category): Promise<void> {
    if (
      confirm(
        `Supprimer la catégorie « ${category.name} » ? Ses opérations seront gardées, sans catégorie.`,
      )
    ) {
      await this.run(() => firstValueFrom(this.api.deleteCategory(category.id)));
    }
  }

  protected isExisting(value: Category | 'new' | null): value is Category {
    return value !== null && value !== 'new';
  }

  private async run(action: () => Promise<unknown>): Promise<void> {
    this.pending.set(true);
    this.error.set(null);
    try {
      await action();
      this.close();
      this.changed.emit();
    } catch (e) {
      this.error.set(apiErrorMessage(e));
    } finally {
      this.pending.set(false);
    }
  }
}
