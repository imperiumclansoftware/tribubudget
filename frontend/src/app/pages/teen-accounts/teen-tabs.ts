import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { Icon } from '../../shared/icon';

/** For a parent: back to the family, and the pages of a teenager they oversee. */
@Component({
  selector: 'app-teen-tabs',
  imports: [RouterLink, RouterLinkActive, Icon],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <a class="back" routerLink="/famille"><app-icon name="left" [size]="16" /> Famille</a>
    <nav class="segmented" aria-label="Pages de l’adolescent">
      @for (tab of tabs(); track tab.path) {
        <a
          [routerLink]="tab.path"
          routerLinkActive="active"
          [routerLinkActiveOptions]="{ exact: true }"
          ariaCurrentWhenActive="page"
          >{{ tab.label }}</a
        >
      }
    </nav>
  `,
  styles: `
    :host {
      display: grid;
      grid-template-columns: minmax(0, 1fr);
      gap: 8px;
    }
    .back {
      display: inline-flex;
      align-items: center;
      gap: 0.2rem;
      justify-self: start;
      min-height: var(--touch-target);
      font-weight: 700;
      text-decoration: none;
    }
    @media (max-width: 599px) {
      .segmented > a {
        padding: 0 4px;
        font-size: 0.8rem;
      }
    }
    @media (min-width: 1024px) {
      .segmented {
        justify-self: start;
      }
    }
  `,
})
export class TeenTabs {
  readonly teenId = input.required<string>();

  protected readonly tabs = computed(() => {
    const base = `/famille/ado/${this.teenId()}`;
    return [
      { path: base, label: 'Opérations' },
      { path: `${base}/recurrentes`, label: 'Récurrentes' },
      { path: `${base}/budgets`, label: 'Budgets' },
      { path: `${base}/projets`, label: 'Projets' },
    ];
  });
}
