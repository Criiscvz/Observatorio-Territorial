import { Component, ChangeDetectionStrategy } from '@angular/core';
import { AtlasCategoriasComponent } from './atlas-categorias.component';

@Component({
  selector: 'app-atlas-categorias-page',
  standalone: true,
  imports: [AtlasCategoriasComponent],
  changeDetection: ChangeDetectionStrategy.Eager,
  template: '<app-atlas-categorias />',
})
export class AtlasCategoriasPageComponent {}
