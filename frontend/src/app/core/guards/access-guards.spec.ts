import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { CanActivateFn, Router, provideRouter } from '@angular/router';
import { firstValueFrom, isObservable, throwError } from 'rxjs';
import type { MockInstance } from 'vitest';
import { environment } from '../../../environments/environment';
import { User, UserRole } from '../models';
import { AuthService } from '../services/auth.service';
import { authGuard, guestGuard } from './auth.guard';
import { adminGuard, roleGuard } from './role.guard';

describe('Route access with the current session', () => {
  const user: User = { id: 7, name: 'Usuario de prueba', email: 'usuario@example.test', rol: 'USER' };
  const publicationsGuard = roleGuard('ADMIN', 'ADMIN_OBSERVATORIO', 'EDITOR');
  let auth: AuthService;
  let http: HttpTestingController;
  let router: Router;
  let navigate: MockInstance<Router['navigate']>;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    auth = TestBed.inject(AuthService);
    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    navigate = vi.spyOn(router, 'navigate').mockResolvedValue(true);
  });

  afterEach(() => http.verify());

  function decision(guard: CanActivateFn) {
    const state = router.routerState.snapshot;
    const result = TestBed.runInInjectionContext(() => guard(state.root, state));
    return isObservable(result) ? firstValueFrom(result) : result;
  }

  it('allows a known session without rechecking the user', () => {
    auth.updateUser(user);

    expect(decision(authGuard)).toBe(true);
    http.expectNone(`${environment.apiUrl}/user`);
    expect(navigate).not.toHaveBeenCalled();
  });

  it('waits for the cookie session on a protected route and redirects when it expired', async () => {
    const allowed = decision(authGuard);
    http.expectOne(`${environment.apiUrl}/user`).flush(user);
    expect(await allowed).toBe(true);
    expect(navigate).not.toHaveBeenCalled();

    auth.clearAuthSilent();
    const denied = decision(authGuard);
    http.expectOne(`${environment.apiUrl}/user`).flush({}, { status: 419, statusText: 'Page Expired' });
    expect(await denied).toBe(false);
    expect(navigate).toHaveBeenCalledExactlyOnceWith(['/auth/login']);
  });

  it('keeps sign-in reachable for guests while the backend warms up', () => {
    expect(decision(guestGuard)).toBe(true);
    http.expectNone(`${environment.apiUrl}/user`);
    expect(navigate).not.toHaveBeenCalled();
  });

  it.each<[UserRole, string]>([
    ['ADMIN', '/admin/dashboard'],
    ['ADMIN_OBSERVATORIO', '/admin/dashboard'],
    ['EDITOR', '/admin/dashboard'],
    ['SUBSCRIBER', '/publico/departamentos'],
  ])('redirects a signed-in %s away from the sign-in form', (rol, destination) => {
    auth.updateUser({ ...user, rol });

    expect(decision(guestGuard)).toBe(false);
    expect(navigate).toHaveBeenCalledExactlyOnceWith([destination]);
  });

  it('admits an administrator and redirects a signed-in supervisor from an admin-only route', () => {
    auth.updateUser({ ...user, rol: 'ADMIN' });
    expect(decision(adminGuard)).toBe(true);
    expect(navigate).not.toHaveBeenCalled();

    auth.updateUser({ ...user, rol: 'ADMIN_OBSERVATORIO' });
    expect(decision(adminGuard)).toBe(false);
    expect(navigate).toHaveBeenCalledExactlyOnceWith(['/admin/dashboard']);
    http.expectNone(`${environment.apiUrl}/user`);
  });

  it.each<[UserRole, boolean]>([['ADMIN', true], ['EDITOR', false]])(
    'checks the restored role %s before admitting a fresh tab to an admin-only route',
    async (rol, expected) => {
      const access = decision(adminGuard);
      http.expectOne(`${environment.apiUrl}/user`).flush({ ...user, rol });

      expect(await access).toBe(expected);
      if (expected) expect(navigate).not.toHaveBeenCalled();
      else expect(navigate).toHaveBeenCalledExactlyOnceWith(['/admin/dashboard']);
    },
  );

  it('admits an editor to the publication workspace and redirects a signed-in subscriber', () => {
    auth.updateUser({ ...user, rol: 'EDITOR' });
    expect(decision(publicationsGuard)).toBe(true);
    expect(navigate).not.toHaveBeenCalled();

    auth.updateUser({ ...user, rol: 'SUBSCRIBER' });
    expect(decision(publicationsGuard)).toBe(false);
    expect(navigate).toHaveBeenCalledExactlyOnceWith(['/admin/dashboard']);
    http.expectNone(`${environment.apiUrl}/user`);
  });

  it.each<[UserRole | null, boolean, string | null]>([
    ['ADMIN_OBSERVATORIO', true, null],
    ['USER', false, '/admin/dashboard'],
    [null, false, '/auth/login'],
  ])('uses the restored role %s for a publication route opened in a fresh tab', async (rol, allowed, destination) => {
    const access = decision(publicationsGuard);
    const request = http.expectOne(`${environment.apiUrl}/user`);
    if (rol) request.flush({ ...user, rol });
    else request.flush({}, { status: 401, statusText: 'Unauthorized' });

    expect(await access).toBe(allowed);
    if (destination) expect(navigate).toHaveBeenCalledExactlyOnceWith([destination]);
    else expect(navigate).not.toHaveBeenCalled();
  });

  it.each([
    ['authentication', authGuard],
    ['administrator role', adminGuard],
    ['publication role', publicationsGuard],
  ] as const)('denies the %s guard if session recovery itself throws', async (_, guard) => {
    vi.spyOn(auth, 'checkAuth').mockReturnValue(throwError(() => new Error('Session recovery failed')));

    expect(await decision(guard)).toBe(false);
    expect(navigate).toHaveBeenCalledExactlyOnceWith(['/auth/login']);
  });
});
