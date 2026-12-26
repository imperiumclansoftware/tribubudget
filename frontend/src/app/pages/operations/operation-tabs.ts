import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { RouterLink, RouterLinkActive } from '@angular/router';

/** Switches between the operations and the recurring operations, of the household or of the teenager signed in. */
@Component({
  selector: 'app-operation-tabs',
  imports: [RouterLink, RouterLinkActive],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <nav class="segmented" aria-label="Type d’opérations">
      <a
        [routerLink]="base()"
        routerLinkActive="active"
        [routerLinkActiveOptions]="{ exact: true }"
        ariaCurrentWhenActive="page"
        >Toutes</a
      >
      <a
        [routerLink]="base() + '/recurrentes'"
        routerLinkActive="active"
        ariaCurrentWhenActive="page"
        >Récurrentes</a
      >
    </nav>
  `,
})
export class OperationTabs {
  readonly base = input('/operations');
}
