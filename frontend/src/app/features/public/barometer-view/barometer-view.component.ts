import { CommonModule, isPlatformBrowser } from '@angular/common';
import { Component, computed, DestroyRef, inject, OnInit, PLATFORM_ID, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { MatTabsModule } from '@angular/material/tabs';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { CategoriaDataset, CategoriaDatasetItem } from '@core/models';
import type { CatalogPublication } from '@core/models/publicacion/public-catalog.interface';
import { CategoriaService } from '@core/services/categoria.service';
import { PublicCatalogService } from '@core/services/public-catalog.service';
import { AuthService } from '@core/services/auth.service';
import { PublicacionService } from '@core/services/publicacion.service';
import { SubscriberAccessDialogComponent } from '@shared/components/subscriber-access-dialog';
import { TranslateModule } from '@ngx-translate/core';
import { hasPublicPdf, toPublicLibraryItem } from '../components/public-library-publication';
import type { PublicLibraryPublication } from '../components/public-library-publication';

type BarometerPublicationType = 'ARTICULO' | 'REPORTE';

interface PublicationPageState {
  items: CatalogPublication[];
  page: number;
  lastPage: number;
  total: number;
  loading: boolean;
  error: boolean;
}

interface PublicationGroup {
  label: string;
  color: string;
  items: (PublicLibraryPublication & { subscriberOnly: boolean })[];
}

const INITIAL_PUBLICATION_PAGE: PublicationPageState = {
  items: [], page: 0, lastPage: 1, total: 0, loading: false, error: false,
};

@Component({
  selector: 'app-barometer-view',
  standalone: true,
  imports: [
    CommonModule,
    RouterLink,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatProgressSpinnerModule,
    MatDialogModule,
    MatSnackBarModule,
    MatChipsModule,
    MatTabsModule,
    TranslateModule,
  ],
  templateUrl: './barometer-view.component.html',
  styleUrl: './barometer-view.component.scss',
})
export class BarometerViewComponent implements OnInit {
  private readonly platformId = inject(PLATFORM_ID);
  private readonly route = inject(ActivatedRoute);
  private readonly categoriaService = inject(CategoriaService);
  private readonly catalog = inject(PublicCatalogService);
  private readonly authService = inject(AuthService);
  private readonly publicacionService = inject(PublicacionService);
  private readonly dialog = inject(MatDialog);
  private readonly snackBar = inject(MatSnackBar);
  private readonly destroyRef = inject(DestroyRef);

  categoria = signal<CategoriaDataset | null>(null);
  datasets = signal<CategoriaDatasetItem[]>([]);
  private readonly publicationPages = {
    ARTICULO: signal(INITIAL_PUBLICATION_PAGE),
    REPORTE: signal(INITIAL_PUBLICATION_PAGE),
  };
  readonly articles = this.publicationPages.ARTICULO.asReadonly();
  readonly reports = this.publicationPages.REPORTE.asReadonly();
  loading = signal(true);
  error = signal(false);
  codigo = '';

  // ─── PWA Install Prompt ───
  private readonly deferredPrompt = signal<any>(null);
  readonly canInstall = computed(() => !!this.deferredPrompt());
  installOutcome = signal<'accepted' | 'dismissed' | null>(null);

  /** Maps category codes to i18n key segments */
  private readonly categoryI18nMap: Record<string, string> = {
    INVESTIGACION: 'research',
    VINCULACION: 'linkage',
    BAROMETRO: 'barometerUleam',
  };

  private readonly datasetColors = [
    '#6366F1',
    '#EC4899',
    '#14B8A6',
    '#F59E0B',
    '#EF4444',
    '#8B5CF6',
    '#06B6D4',
    '#84CC16',
    '#F97316',
    '#3B82F6',
  ];

  readonly articulosAgrupados = computed(() => this.groupPublications(this.articles().items, 'ARTICULO'));
  readonly reportesAgrupados = computed(() => this.groupPublications(this.reports().items, 'REPORTE'));
  readonly hasPdf = hasPublicPdf;

  get i18nSection(): string {
    return this.categoryI18nMap[this.codigo.toUpperCase()] || 'research';
  }

  get totalRegistros(): number {
    return this.datasets().reduce((sum, ds) => sum + (ds.total_registros || 0), 0);
  }

  ngOnInit(): void {
    if (isPlatformBrowser(this.platformId)) {
      // Capture PWA install prompt
      window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        this.deferredPrompt.set(e);
      });

      // Listen for successful installation
      window.addEventListener('appinstalled', () => {
        this.deferredPrompt.set(null);
        this.installOutcome.set('accepted');
      });

      this.route.params.pipe(takeUntilDestroyed(this.destroyRef)).subscribe((params) => {
        this.codigo = params['codigo'] || 'investigacion';
        this.loadData();
      });
      this.loadPublications('ARTICULO');
      this.loadPublications('REPORTE');
    } else {
      this.loading.set(false);
    }
  }

  loadData(): void {
    this.loading.set(true);
    this.error.set(false);
    const uppercaseCode = this.codigo.toUpperCase();
    const categoryCode = Object.hasOwn(this.categoryI18nMap, uppercaseCode) ? uppercaseCode : this.codigo;

    // Load category info
    this.categoriaService.getCategoriaByCodigo(categoryCode).subscribe({
      next: (cat) => this.categoria.set(cat),
      error: () => {},
    });

    // Load datasets for this category
    this.categoriaService.getDatasetsByCategoria(categoryCode).subscribe({
      next: (datasets) => {
        this.datasets.set(datasets || []);
        this.loading.set(false);
      },
      error: () => {
        this.datasets.set([]);
        this.error.set(true);
        this.loading.set(false);
      },
    });
  }

  loadPublications(type: BarometerPublicationType): void {
    const state = this.publicationPages[type];
    const current = state();
    if (current.loading || current.page >= current.lastPage) return;

    state.set({ ...current, loading: true, error: false });
    this.catalog.getPage(null, type, current.page + 1).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: ({ data, meta }) => {
        const items = new Map(current.items.map(item => [item.resource_key, item]));
        for (const item of data) items.set(item.resource_key, item);
        state.set({
          items: [...items.values()], page: meta.current_page, lastPage: meta.last_page,
          total: meta.total, loading: false, error: false,
        });
      },
      error: () => state.set({ ...current, loading: false, error: true }),
    });
  }

  private groupPublications(items: CatalogPublication[], type: BarometerPublicationType): PublicationGroup[] {
    const role = String(this.authService.user()?.rol ?? '').toUpperCase();
    const subscriber = this.authService.isAuthenticated() &&
      ['ADMIN', 'SUBSCRIBER', 'SUSCRIPTOR', 'SUBSCRIPTOR'].includes(role);
    const fallback = type === 'ARTICULO' ? { label: 'Artículos ULEAM', color: '#C8102E' }
      : { label: 'Reportes ULEAM', color: '#6366F1' };
    const groups = new Map<string, PublicationGroup>();
    for (const item of items) {
      const label = item.categoria?.nombre ?? fallback.label;
      let group = groups.get(label);
      if (!group) {
        group = { label, color: item.categoria?.color ?? fallback.color, items: [] };
        groups.set(label, group);
      }
      group.items.push({ ...toPublicLibraryItem(item, type, subscriber), subscriberOnly: item.solo_suscriptores });
    }
    return [...groups.values()];
  }

  getDatasetColor(index: number): string {
    return this.categoria()?.color || this.datasetColors[index % this.datasetColors.length];
  }

  getTypeClass(tipo: string): string {
    switch (tipo) {
      case 'NUMERICO':
        return 'type-numeric';
      case 'CATEGORICO':
        return 'type-categoric';
      case 'FECHA':
        return 'type-date';
      default:
        return 'type-text';
    }
  }

  async installApp(): Promise<void> {
    const prompt = this.deferredPrompt();
    if (!prompt) return;
    prompt.prompt();
    const { outcome } = await prompt.userChoice;
    this.installOutcome.set(outcome);
    this.deferredPrompt.set(null);
  }

  showSubscriberMessage(): void {
    this.dialog.open(SubscriberAccessDialogComponent, {
      width: 'min(92vw, 460px)',
      maxWidth: '92vw',
      panelClass: 'subscriber-access-dialog-panel',
      backdropClass: 'subscriber-access-dialog-backdrop',
      autoFocus: false,
      restoreFocus: false,
      data: {
        title: 'Contenido exclusivo para suscriptores',
        message:
          'Este contenido está disponible exclusivamente para usuarios suscriptores. Inicie sesión con una cuenta suscriptora o suscríbase para obtener acceso.',
        icon: 'lock',
        closeText: 'Entendido',
      },
    });
  }

  openPdf(item: PublicLibraryPublication): void {
    if (!this.hasPdf(item)) return;
    this.publicacionService
      .openPdf(item)
      .subscribe((opened) => {
        if (!opened) {
          this.snackBar.open('No hay PDF disponible para esta publicación.', 'Cerrar', {
            duration: 3500,
          });
        }
      });
  }
}
