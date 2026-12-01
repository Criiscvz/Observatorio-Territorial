import { TestBed } from '@angular/core/testing';
import { MatDialog } from '@angular/material/dialog';
import { MatSnackBar } from '@angular/material/snack-bar';
import { ActivatedRoute } from '@angular/router';
import type { CatalogPage, CatalogPublication, CatalogPublicationType } from '@core/models/publicacion/public-catalog.interface';
import { AuthService } from '@core/services/auth.service';
import { CategoriaService } from '@core/services/categoria.service';
import { PublicCatalogService } from '@core/services/public-catalog.service';
import { PublicacionService } from '@core/services/publicacion.service';
import { of, Subject, throwError } from 'rxjs';
import { BarometerViewComponent } from './barometer-view.component';

function publication(id: string, tipo: CatalogPublicationType, fields: Partial<CatalogPublication> = {}): CatalogPublication {
  return {
    id, tipo, resource_key: `publicaciones:${id}`, origen: 'publicaciones', codigo: null, titulo: id,
    descripcion: null, autores: [], fuente: null, fecha_publicacion: null, fecha_recepcion: null,
    departamento_id: null, solo_suscriptores: false, bloqueado: false, link_url: null,
    download_url: null, ficha_indicador: null, sharepoint_url: null, ...fields,
  };
}

function catalogPage(data: CatalogPublication[], currentPage = 1, lastPage = 1, total = data.length): CatalogPage {
  return {
    data, counts: { ARTICULO: 0, REPORTE: 0, LIBRO: 0 },
    meta: { current_page: currentPage, last_page: lastPage, total, per_page: 20, from: null, to: null },
  };
}

describe('BarometerViewComponent', () => {
  const getPage = vi.fn<PublicCatalogService['getPage']>();
  const getCategoriaByCodigo = vi.fn(() => of(null));
  const getDatasetsByCategoria = vi.fn(() => of([]));
  const openPdf = vi.fn(() => of(true));

  beforeEach(() => {
    getPage.mockReset();
    getCategoriaByCodigo.mockClear();
    getDatasetsByCategoria.mockClear();
    openPdf.mockClear();
    TestBed.configureTestingModule({ providers: [
      { provide: PublicCatalogService, useValue: { getPage } },
      { provide: CategoriaService, useValue: { getCategoriaByCodigo, getDatasetsByCategoria } },
      { provide: ActivatedRoute, useValue: { params: of({ codigo: 'vinculacion' }) } },
      { provide: AuthService, useValue: { user: () => ({ rol: 'ADMIN' }), isAuthenticated: () => true } },
      { provide: PublicacionService, useValue: { openPdf } },
      { provide: MatDialog, useValue: {} },
      { provide: MatSnackBar, useValue: {} },
    ] }).overrideTemplate(BarometerViewComponent, '');
  });

  it('consulta artículos y reportes en el catálogo y conserva los datasets y las fichas', () => {
    const article = publication('Artículo', 'ARTICULO', {
      autores: ['Ana', 'Luis'], categoria: { id: 'cat', nombre: 'Investigación', color: '#123456' },
    });
    const report = publication('Reporte', 'REPORTE', {
      ficha_indicador: '/api/reportes/fichas/reporte.pdf', link_url: 'https://app.powerbi.com/view?r=sample',
    });
    const locked = publication('Restringido', 'REPORTE', {
      bloqueado: true, solo_suscriptores: true, download_url: '/api/locked.pdf',
      link_url: 'https://app.powerbi.com/view?r=sample',
    });
    getPage.mockReturnValueOnce(of(catalogPage([article]))).mockReturnValueOnce(of(catalogPage([report, locked])));
    const fixture = TestBed.createComponent(BarometerViewComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    expect(component.i18nSection).toBe('linkage');
    expect(getCategoriaByCodigo).toHaveBeenCalledExactlyOnceWith('VINCULACION');
    expect(getDatasetsByCategoria).toHaveBeenCalledExactlyOnceWith('VINCULACION');
    expect(getPage.mock.calls).toEqual([[null, 'ARTICULO', 1], [null, 'REPORTE', 1]]);
    expect(component.articulosAgrupados()[0]).toMatchObject({
      label: 'Investigación', color: '#123456', items: [{ title: 'Artículo', authors: 'Ana, Luis' }],
    });
    const [publicItem, lockedItem] = component.reportesAgrupados()[0].items;
    expect(publicItem).toMatchObject({ title: 'Reporte', reportUrl: report.link_url, download_url: report.ficha_indicador });
    expect(lockedItem).toMatchObject({ locked: true, reportUrl: null, download_url: null });
    component.openPdf(lockedItem);
    component.openPdf(publicItem);
    expect(openPdf).toHaveBeenCalledExactlyOnceWith(publicItem);
  });

  it('reintenta la página fallida, evita solicitudes simultáneas y conserva las filas ya cargadas', () => {
    const first = publication('Primero', 'ARTICULO');
    const second = publication('Segundo', 'ARTICULO');
    const pageTwo = new Subject<CatalogPage>();
    getPage.mockReturnValueOnce(of(catalogPage([first], 1, 2, 2)))
      .mockReturnValueOnce(of(catalogPage([])))
      .mockReturnValueOnce(throwError(() => new Error('Error temporal')))
      .mockReturnValueOnce(pageTwo);
    const fixture = TestBed.createComponent(BarometerViewComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    component.loadPublications('ARTICULO');
    expect(component.articles()).toMatchObject({ items: [first], page: 1, error: true });
    component.loadPublications('ARTICULO');
    component.loadPublications('ARTICULO');
    expect(getPage.mock.calls.slice(2)).toEqual([[null, 'ARTICULO', 2], [null, 'ARTICULO', 2]]);
    pageTwo.next(catalogPage([first, second], 2, 2, 2));
    pageTwo.complete();
    expect(component.articles()).toMatchObject({ items: [first, second], page: 2, total: 2, error: false });
    component.loadPublications('ARTICULO');
    expect(getPage).toHaveBeenCalledTimes(4);
  });
});
