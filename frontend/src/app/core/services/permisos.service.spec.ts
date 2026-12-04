import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { environment } from '../../../environments/environment';
import { User, UserRole } from '../models';
import { PermisoConfig } from '../models/permisos';
import { AuthService } from './auth.service';
import { PermisosApiService } from './permisos-api.service';
import { PermisosService } from './permisos.service';

describe('Permissions loaded and saved through the API', () => {
  const target = 27;
  const other = 28;
  const cacheKey = (id: number) => `observatorio_frontend_permisos_${id}`;
  const admin: User = { id: 1, name: 'Administración', email: 'admin@example.test', rol: 'ADMIN' };
  const previous: PermisoConfig[] = [{ modulo: 'observatorios', departamento_id: 'salud', nivel: 'lectura' }];
  let permissions: PermisosService;
  let http: HttpTestingController;
  let auth: AuthService;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    localStorage.removeItem(cacheKey(target));
    localStorage.removeItem(cacheKey(other));
    permissions = TestBed.inject(PermisosService);
    http = TestBed.inject(HttpTestingController);
    auth = TestBed.inject(AuthService);
    auth.updateUser(admin);
  });

  afterEach(() => {
    http.verify();
    localStorage.removeItem(cacheKey(target));
    localStorage.removeItem(cacheKey(other));
  });

  it.each<[UserRole, string]>([['ADMIN', '/permisos'], ['ADMIN_OBSERVATORIO', '/observatorio-admin']])(
    'scopes the %s read and write to the matching API and caches only the confirmed response',
    (rol, base) => {
      auth.updateUser({ ...admin, rol });
      const url = `${environment.apiUrl}${base}/users/${target}/permisos`;
      const reading = vi.fn();
      permissions.syncFromBackend(target).subscribe(reading);
      http.expectOne({ url, method: 'GET' }).flush(previous);
      expect(reading).toHaveBeenCalledExactlyOnceWith(previous);
      expect(permissions.getUserPermisos(target)).toEqual(previous);
      expect(permissions.getUserPermisos(other)).toEqual([]);

      const requested: PermisoConfig[] = [{ modulo: 'observatorios', departamento_id: 'salud', nivel: 'escritura' }];
      const saved: PermisoConfig[] = [{ ...requested[0], puede_revisar: false }];
      const result = vi.fn();
      permissions.saveUserPermisos(target, requested).subscribe(result);
      const write = http.expectOne({ url, method: 'PUT' });
      expect(write.request.body).toEqual({ permisos: requested });
      expect(permissions.getUserPermisos(target)).toEqual(previous);
      expect(permissions.getUserPermisos(other)).toEqual([]);

      const response = { message: 'Permisos guardados.', permisos: saved };
      write.flush(response);
      expect(result).toHaveBeenCalledExactlyOnceWith(response);
      expect(permissions.getUserPermisos(target)).toEqual(saved);
      expect(localStorage.getItem(cacheKey(target))).toBe(JSON.stringify(saved));
      expect(localStorage.getItem(cacheKey(other))).toBeNull();
    },
  );

  it('preserves the last confirmed display data when a supervisor’s save is denied', () => {
    localStorage.setItem(cacheKey(target), JSON.stringify(previous));
    auth.updateUser({ ...admin, rol: 'ADMIN_OBSERVATORIO' });
    const next = vi.fn();
    const error = vi.fn();
    permissions.saveUserPermisos(target, []).subscribe({ next, error });
    http.expectOne({ url: `${environment.apiUrl}/observatorio-admin/users/${target}/permisos`, method: 'PUT' })
      .flush({}, { status: 403, statusText: 'Forbidden' });

    expect(next).not.toHaveBeenCalled();
    expect(error).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({ status: 403 }));
    expect(permissions.getUserPermisos(target)).toEqual(previous);
    expect(localStorage.getItem(cacheKey(target))).toBe(JSON.stringify(previous));
  });

  it('keeps the own-permissions request separate from managing another user', () => {
    auth.updateUser({ ...admin, rol: 'ADMIN_OBSERVATORIO' });
    const result = vi.fn();

    TestBed.inject(PermisosApiService).getMyPermisos().subscribe(result);
    http.expectOne({ url: `${environment.apiUrl}/permisos/mis-permisos`, method: 'GET' }).flush(previous);

    expect(result).toHaveBeenCalledExactlyOnceWith(previous);
  });

  it('displays the scoped level before the general level and preserves an explicit denial', () => {
    const assigned: PermisoConfig[] = [
      { modulo: 'observatorios', departamento_id: null, nivel: 'escritura' },
      { modulo: 'observatorios', departamento_id: 'salud', nivel: 'ninguno' },
      { modulo: 'atlas', nivel: 'lectura' },
    ];
    localStorage.setItem(cacheKey(target), JSON.stringify(assigned));

    expect(permissions.getNivel(target, 'observatorios', 'salud')).toBe('ninguno');
    expect(permissions.getNivel(target, 'observatorios')).toBe('escritura');
    expect(permissions.puedeVer(target, 'observatorios', 'salud')).toBe(false);
    expect(permissions.puedeVer(target, 'atlas')).toBe(true);
    expect(permissions.puedeEditar(target, 'atlas')).toBe(false);
    expect(permissions.esAdmin(target, 'observatorios')).toBe(false);
    expect(permissions.puedeVer(other, 'atlas')).toBe(false);
  });

  it('uses the highest assigned observatory level in the unscoped summary', () => {
    const scoped: PermisoConfig[] = [
      ...previous,
      { modulo: 'observatorios', departamento_id: 'laboral', nivel: 'admin' },
    ];
    localStorage.setItem(cacheKey(target), JSON.stringify(scoped));

    expect(permissions.getNivel(target, 'observatorios')).toBe('admin');
    expect(permissions.esAdmin(target, 'observatorios', 'laboral')).toBe(true);
    expect(permissions.puedeEditar(target, 'observatorios', 'salud')).toBe(false);
    expect(permissions.getNivel(target, 'reportes')).toBe('ninguno');
  });
});
