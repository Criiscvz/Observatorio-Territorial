import { CommonModule } from '@angular/common';
import { Component, DestroyRef, computed, inject, signal, ChangeDetectionStrategy } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSelectModule } from '@angular/material/select';

import { Departamento } from '@core/models';
import { AtlasCategoria, AtlasCategoriaService } from '@core/services/atlas-categoria.service';
import {
  SharePointAtlasImportResponse,
  SharePointBrowserItem,
  SharePointBrowseResponse,
} from '@core/models/publicacion/publicacion.interface';
import {
  PublicacionService,
  SharePointImportTarget,
} from '@core/services/publicacion.service';

interface DialogData {
  categoriaId?: string | null;
  departamentos: Departamento[];
  target?: SharePointImportTarget;
  context?: 'global-atlas' | 'observatorio';
}

@Component({
  selector: 'app-sharepoint-atlas-import-dialog',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    MatButtonModule,
    MatCheckboxModule,
    MatDialogModule,
    MatFormFieldModule,
    MatIconModule,
    MatProgressSpinnerModule,
    MatSelectModule,
  ],
  templateUrl: './sharepoint-atlas-import-dialog.component.html',
  changeDetection: ChangeDetectionStrategy.Eager,
  styleUrl: './sharepoint-atlas-import-dialog.component.scss',
})
export class SharePointAtlasImportDialogComponent {
  private readonly categoriaService = inject(AtlasCategoriaService);
  readonly categorias = signal<AtlasCategoria[]>([]);
  private readonly publicacionService = inject(PublicacionService);
  private readonly dialogRef = inject(MatDialogRef<SharePointAtlasImportDialogComponent>);
  private readonly destroyRef = inject(DestroyRef);
  readonly data = inject<DialogData>(MAT_DIALOG_DATA);
  readonly selectedCategoryId = signal(this.data.categoriaId ?? '');
  readonly categoriesLoading = signal(false);
  readonly categoriesError = signal(false);
  readonly target: SharePointImportTarget = this.data.target ?? 'atlas';
  readonly isObservatorioContext = this.data.context === 'observatorio';
  readonly isGlobalAtlasContext = this.target === 'atlas' && !this.isObservatorioContext;
  readonly rootLabel = this.target === 'articulos' || this.target === 'reportes' ? 'Barómetro' : 'Atlas';
  readonly destinationLabel =
    this.target === 'articulos'
      ? 'Artículos'
      : this.target === 'reportes'
        ? 'Reportes'
        : this.isObservatorioContext
          ? 'Libros PDF'
          : 'Atlas PDF';

  selectedDepartamentoId = signal<string>(this.data.departamentos[0]?.id ?? '');
  browser = signal<SharePointBrowseResponse | null>(null);
  loading = signal(false);
  importing = signal(false);
  error = signal<string | null>(null);
  selectedFiles = signal<Map<string, SharePointBrowserItem>>(new Map());
  private readonly folderCache = new Map<string, SharePointBrowseResponse>();

  visiblePdfItems = computed(() => this.browser()?.items.filter((item) => item.selectable) ?? []);
  selectedCount = computed(() => this.selectedFiles().size);
  allVisibleSelected = computed(() => {
    const visible = this.visiblePdfItems();
    return visible.length > 0 && visible.every((item) => this.selectedFiles().has(item.id));
  });

  constructor() {
    if (this.isGlobalAtlasContext) {
      this.categoriesLoading.set(true);
      this.categoriaService.list().pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
        next: items => { this.categorias.set(items); this.categoriesLoading.set(false); },
        error: () => { this.categoriesError.set(true); this.categoriesLoading.set(false); },
      });
    }
    if (this.isGlobalAtlasContext || this.selectedDepartamentoId()) {
      this.loadFolder(null);
    }
  }

  changeDepartamento(departamentoId: string): void {
    this.selectedDepartamentoId.set(departamentoId);
    this.selectedFiles.set(new Map());
    this.folderCache.clear();
    this.loadFolder(null);
  }

  loadFolder(itemId: string | null): void {
    const departamentoId = this.selectedDepartamentoId();
    if (!this.isGlobalAtlasContext && !departamentoId) return;
    const cacheKey = `${this.isGlobalAtlasContext ? 'global-atlas' : departamentoId}:${itemId ?? 'root'}`;
    const cachedFolder = this.folderCache.get(cacheKey);
    if (cachedFolder) {
      this.browser.set(cachedFolder);
      this.loading.set(false);
      this.error.set(null);
      return;
    }

    this.loading.set(true);
    this.error.set(null);
    const request = this.isGlobalAtlasContext
      ? this.publicacionService.browseGlobalAtlasSharePointFolder(itemId)
      : this.publicacionService.browseSharePointFolder(departamentoId, this.target, itemId);

    request
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (browser) => {
          this.folderCache.set(cacheKey, browser);
          this.browser.set(browser);
          this.loading.set(false);
        },
        error: () => {
          this.error.set('No se pudo cargar la carpeta de SharePoint.');
          this.loading.set(false);
        },
      });
  }

  openFolder(item: SharePointBrowserItem): void {
    if (item.type === 'folder') {
      this.loadFolder(item.id);
    }
  }

  goBack(): void {
    const parent = this.browser()?.parent;
    if (parent?.id) {
      this.loadFolder(parent.id);
    }
  }

  toggleFile(item: SharePointBrowserItem, checked: boolean): void {
    if (!item.selectable) return;
    const next = new Map(this.selectedFiles());
    checked ? next.set(item.id, item) : next.delete(item.id);
    this.selectedFiles.set(next);
  }

  toggleVisible(checked: boolean): void {
    const next = new Map(this.selectedFiles());
    for (const item of this.visiblePdfItems()) {
      checked ? next.set(item.id, item) : next.delete(item.id);
    }
    this.selectedFiles.set(next);
  }

  isSelected(item: SharePointBrowserItem): boolean {
    return this.selectedFiles().has(item.id);
  }

  importSelected(): void {
    const departamentoId = this.selectedDepartamentoId();
    const ids = Array.from(this.selectedFiles().keys());
    if ((!this.isGlobalAtlasContext && !departamentoId) || ids.length === 0 || this.importing()) return;
    if (this.isGlobalAtlasContext && (this.categoriesLoading() || this.categoriesError())) return;

    this.importing.set(true);
    this.dialogRef.disableClose = true;
    this.error.set(null);
    const request = this.isGlobalAtlasContext
      ? this.publicacionService.importManyGlobalAtlasSharePoint(ids, this.selectedCategoryId() || null)
      : this.publicacionService.importManySharePoint(departamentoId, this.target, ids);

    request
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (result) => this.dialogRef.close(result),
        error: (error) => {
          this.error.set(error?.status === 422 ? 'La categoría o los archivos seleccionados ya no están disponibles. Revisa la selección.' : 'No se pudo completar la importación desde SharePoint.');
          this.importing.set(false);
          this.dialogRef.disableClose = false;
        },
      });
  }

  cancel(): void {
    if (this.importing()) return;
    this.dialogRef.close(null);
  }

  formatSize(size?: number | null): string {
    if (!size) return '-';
    if (size < 1024 * 1024) return `${Math.round(size / 1024)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
  }

  resultMessage(result: SharePointAtlasImportResponse): string {
    return [
      `${result.totals.imported} importados`,
      `${result.totals.duplicates} duplicados`,
      `${result.totals.rejected} rechazados`,
      `${result.totals.errors} errores`,
    ].join(' · ');
  }
}
