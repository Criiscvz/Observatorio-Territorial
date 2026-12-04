import { TestBed } from '@angular/core/testing';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideHttpClient } from '@angular/common/http';
import { Router } from '@angular/router';
import { AuthService } from './auth.service';
import { ApiService } from './api.service';
import { environment } from '../../../environments/environment';
import { AuthSessionService } from './auth-session.service';
import { RegisterRequest } from '../models';

describe('AuthService', () => {
  let service: AuthService;
  let httpMock: HttpTestingController;
  let routerSpy: any;

  const mockUser = {
    id: '1',
    email: 'test@test.com',
    name: 'Test User',
    rol: 'USER',
    perfil: null,
    departamentos: []
  } as any;

  const mockAuthResponse = {
    user: mockUser,
  };

  beforeEach(() => {
    routerSpy = { navigate: vi.fn() };

    TestBed.configureTestingModule({
      providers: [
        AuthService,
        ApiService,
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: Router, useValue: routerSpy }
      ]
    });

    service = TestBed.inject(AuthService);
    httpMock = TestBed.inject(HttpTestingController);
    
    // A cookie-backed session must never leave auth data in browser storage.
    localStorage.clear();
    sessionStorage.clear();
  });

  afterEach(() => {
    httpMock.verify();
  });

  it('should be created', () => {
    expect(service).toBeTruthy();
  });

  describe('login()', () => {
    it('should authenticate through a CSRF-protected cookie session without local storage', () => {
      const loginData = { email: 'test@test.com', password: 'password' };

      service.login(loginData).subscribe(response => {
        expect(response).toEqual(mockAuthResponse);
        expect(service.user()).toEqual(mockUser);
        expect(service.isAuthenticated()).toBe(true);
        expect(localStorage.getItem('auth_token')).toBeNull();
        expect(localStorage.getItem('auth_user')).toBeNull();
      });

      const csrf = httpMock.expectOne('http://localhost:8000/sanctum/csrf-cookie');
      expect(csrf.request.withCredentials).toBe(true);
      csrf.flush({});

      const req = httpMock.expectOne(`${environment.apiUrl}/login`);
      expect(req.request.method).toBe('POST');
      expect(req.request.body).toEqual(loginData);
      
      req.flush(mockAuthResponse);
    });
  });

  describe('logout()', () => {
    it('should call logout API and clear auth data', () => {
      // Setup initial state
      service['userSignal'].set(mockUser);

      service.logout().subscribe(() => {
        expect(service.user()).toBeNull();
        expect(service.isAuthenticated()).toBe(false);
        expect(localStorage.getItem('auth_token')).toBeNull();
        expect(localStorage.getItem('auth_user')).toBeNull();
        expect(localStorage.getItem('auth_expires_at')).toBeNull();
        expect(routerSpy.navigate).toHaveBeenCalledWith(['/publico/departamentos']);
      });

      const req = httpMock.expectOne(`${environment.apiUrl}/logout`);
      expect(req.request.method).toBe('POST');
      req.flush({});
    });

    it('should clear auth data even if API fails', () => {
      service['userSignal'].set(mockUser);

      service.logout().subscribe(() => {
        expect(service.user()).toBeNull();
        expect(routerSpy.navigate).toHaveBeenCalledWith(['/publico/departamentos']);
      });

      const req = httpMock.expectOne(`${environment.apiUrl}/logout`);
      req.error(new ProgressEvent('Network error'));
    });
  });

  describe('checkAuth()', () => {
    it('restores an administrator from the cookie session in a fresh tab without browser storage', () => {
      service.checkAuth().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/user`).flush({...mockUser, rol:'admin'});
      expect(service.isAdmin()).toBe(true);
      expect(service.isAuthenticated()).toBe(true);
      expect(localStorage.length).toBe(0);
      expect(sessionStorage.length).toBe(0);
    });

    it('shares concurrent checks and checks the server again after completion', () => {
      service.checkAuth().subscribe(); service.checkAuth().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/user`).flush(mockUser);
      service.checkAuth().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/user`).flush(mockUser);
      expect(service.isAuthenticated()).toBe(true);
    });

    it('does not restore a pending user response after logout', () => {
      service.checkAuth().subscribe();
      const pending = httpMock.expectOne(`${environment.apiUrl}/user`);
      service.logout().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/logout`).flush({});
      pending.flush(mockUser);
      expect(service.isAuthenticated()).toBe(false);
    });

    it('does not let an old anonymous check erase a more recent login', () => {
      service.checkAuth().subscribe();
      const oldCheck = httpMock.expectOne(`${environment.apiUrl}/user`);
      service.login({email:'test@test.com',password:'password'}).subscribe();
      httpMock.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush({});
      httpMock.expectOne(`${environment.apiUrl}/login`).flush({user:{...mockUser,rol:'ADMIN'}});
      oldCheck.flush({}, {status:401,statusText:'Unauthorized'});
      expect(service.isAdmin()).toBe(true);
    });

    it('does not close a known session on temporary server errors', () => {
      service.updateUser(mockUser);
      service.checkAuth().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/user`).flush({}, {status:503,statusText:'Unavailable'});
      expect(service.isAuthenticated()).toBe(true);
      expect(routerSpy.navigate).not.toHaveBeenCalled();
    });

    it('bounds session checks when the backend remains offline', async () => {
      vi.useFakeTimers();
      try {
        let valid: boolean | undefined;
        service.checkAuth().subscribe(value => valid = value);
        const pending = httpMock.expectOne(`${environment.apiUrl}/user`);
        await vi.advanceTimersByTimeAsync(60001);
        expect(valid).toBe(false);
        expect(pending.cancelled).toBe(true);
        expect(routerSpy.navigate).not.toHaveBeenCalled();
      } finally { vi.useRealTimers(); }
    });

    it('opens the page promptly but still restores a slow cookie session after backend warmup', async () => {
      vi.useFakeTimers();
      try {
        let startupFinished = false;
        TestBed.inject(AuthSessionService).initialize().subscribe(() => startupFinished = true);
        const request = httpMock.expectOne(`${environment.apiUrl}/user`);
        await vi.advanceTimersByTimeAsync(6500);
        expect(startupFinished).toBe(true);
        expect(request.cancelled).toBe(false);
        request.flush({...mockUser, rol:'ADMIN'});
        expect(service.isAdmin()).toBe(true);
        expect(localStorage.length).toBe(0);
      } finally { vi.useRealTimers(); }
    });

    it('should clear a stale session without redirecting the active navigation', () => {
      service['userSignal'].set(mockUser);
      let authenticated: boolean | undefined;

      service.checkAuth().subscribe((result) => (authenticated = result));

      const req = httpMock.expectOne(`${environment.apiUrl}/user`);
      req.flush({ message: 'Unauthenticated.' }, { status: 401, statusText: 'Unauthorized' });

      expect(authenticated).toBe(false);
      expect(service.user()).toBeNull();
      expect(routerSpy.navigate).not.toHaveBeenCalled();
    });
  });

  describe('Role checking', () => {
    it('should correctly identify roles', () => {
      service['userSignal'].set({ rol: 'ADMIN' } as any);
      
      expect(service.isAdmin()).toBe(true);
      expect(service.isUser()).toBe(false);
      expect(service.hasRole('ADMIN')).toBe(true);
      expect(service.hasAnyRole(['ADMIN', 'USER'])).toBe(true);
      expect(service.hasAnyRole(['USER'])).toBe(false);
    });

    it('keeps a supervisor’s review and assignment privileges scoped to the server-provided observatories', () => {
      service.checkAuth().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/user`).flush({
        id: 42,
        name: 'Supervisión',
        email: 'supervision@example.test',
        roles: [{ name: ' admin_observatorio ' }],
        departamentos: [
          { id: 3, nombre: 'Salud', codigo_interno: 'SALUD', role: 'admin', puede_revisar: true },
          { id: 4, nombre: 'Laboral', codigo_interno: 'LAB', role: 'admin', puede_agregar_editores: true },
        ],
      });

      expect(service.isObservatoryAdmin()).toBe(true);
      expect(service.hasWorkspace()).toBe(true);
      expect(service.hasRoleInDepartamento('3', ['ADMIN'])).toBe(true);
      expect(service.hasRoleInDepartamento('9', ['ADMIN'])).toBe(false);
      expect(service.canReviewObservatory()).toBe(true);
      expect(service.canReviewObservatory('3')).toBe(true);
      expect(service.canReviewObservatory('4')).toBe(false);
      expect(service.canReviewObservatory('9')).toBe(false);
      expect(service.canAssignEditors()).toBe(true);

      const supervisor = service.user()!;
      service.updateUser({ ...supervisor, departamentos: supervisor.departamentos?.filter(item => item.id === '3') });
      expect(service.canReviewObservatory('3')).toBe(true);
      expect(service.canAssignEditors()).toBe(false);

      service.clearAuthSilent();
      expect(service.hasRoleInDepartamento('3', ['ADMIN'])).toBe(false);
      expect(service.canReviewObservatory()).toBe(false);
      expect(service.canAssignEditors()).toBe(false);
    });

    it.each([' SUSCRIPTOR ', 'subscriptor'])('recognizes the existing subscriber role %s without granting a workspace', role => {
      service.checkAuth().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/user`).flush({
        id: 43, name: 'Suscripción', email: 'lector@example.test', role,
      });

      expect(service.userRole()).toBe('SUBSCRIBER');
      expect(service.isSubscriber()).toBe(true);
      expect(service.hasWorkspace()).toBe(false);
    });

    it('defaults an unknown role to a regular user even if the payload contains a review flag', () => {
      service.checkAuth().subscribe();
      httpMock.expectOne(`${environment.apiUrl}/user`).flush({
        id: 43, name: 'Cuenta', email: 'cuenta@example.test', role: 'UNRECOGNIZED',
        departamentos: [{ id: '3', rol: 'ADMIN', puede_revisar: true, puede_agregar_editores: true }],
      });

      expect(service.isUser()).toBe(true);
      expect(service.hasWorkspace()).toBe(false);
      expect(service.canReviewObservatory('3')).toBe(false);
      expect(service.canAssignEditors()).toBe(false);
    });
  });

  describe('Registration and email verification', () => {
    const signup: RegisterRequest = {
      name: 'Cuenta de prueba', email: 'Usuario@example.test',
      password: 'test-registration-example', password_confirmation: 'test-registration-example',
    };
    const email = 'usuario@example.test';
    const csrfUrl = new URL('/sanctum/csrf-cookie', environment.apiUrl).toString();

    it.each([true, false])('only keeps the pending email when verification_required is %s', required => {
      const result = vi.fn();
      service.setPendingVerificationEmail('previous@example.test');
      service.register(signup).subscribe(result);
      expect(service.isLoading()).toBe(true);
      httpMock.expectNone(`${environment.apiUrl}/register`);
      httpMock.expectOne({ url: csrfUrl, method: 'GET' }).flush({});
      const request = httpMock.expectOne({ url: `${environment.apiUrl}/register`, method: 'POST' });
      expect(request.request.body).toEqual(signup);

      const response = { message: 'Cuenta creada', email, verification_required: required, email_sent: required, resend_after: 60 };
      request.flush(response);

      expect(result).toHaveBeenCalledExactlyOnceWith(response);
      expect(service.getPendingVerificationEmail()).toBe(required ? email : '');
      expect(service.isLoading()).toBe(false);
      expect(service.isAuthenticated()).toBe(false);
    });

    it('retains the pending address after an invalid code and starts a session only after verification succeeds', () => {
      service.setPendingVerificationEmail(email);
      const changes = vi.fn();
      service.sessionChanges$.subscribe(changes);
      const rejected = vi.fn();
      service.verifyEmail(email, '012345').subscribe({ error: rejected });
      expect(service.isLoading()).toBe(true);
      httpMock.expectOne({ url: csrfUrl, method: 'GET' }).flush({});
      const verify = httpMock.expectOne({ url: `${environment.apiUrl}/verify-email-code`, method: 'POST' });
      expect(verify.request.body).toEqual({ email, code: '012345' });
      verify.flush({}, { status: 422, statusText: 'Unprocessable Content' });
      expect(rejected).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({ status: 422 }));
      expect(service.getPendingVerificationEmail()).toBe(email);
      expect(service.isLoading()).toBe(false);
      expect(service.isAuthenticated()).toBe(false);
      expect(changes).not.toHaveBeenCalled();

      const resent = vi.fn();
      service.resendVerificationCode(email).subscribe(resent);
      httpMock.expectOne({ url: csrfUrl, method: 'GET' }).flush({});
      const resend = httpMock.expectOne({ url: `${environment.apiUrl}/resend-verification-code`, method: 'POST' });
      expect(resend.request.body).toEqual({ email });
      resend.flush({ message: 'Código enviado.', resend_after: 45 });
      expect(resent).toHaveBeenCalledExactlyOnceWith({ message: 'Código enviado.', resend_after: 45 });
      expect(service.getPendingVerificationEmail()).toBe(email);
      expect(service.isAuthenticated()).toBe(false);

      service.verifyEmail(email, '023456').subscribe();
      httpMock.expectOne({ url: csrfUrl, method: 'GET' }).flush({});
      httpMock.expectOne({ url: `${environment.apiUrl}/verify-email-code`, method: 'POST' })
        .flush({ user: { id: 43, name: signup.name, rol: 'USER', email } });
      expect(service.user()?.email).toBe(email);
      expect(service.getPendingVerificationEmail()).toBe('');
      expect(service.isLoading()).toBe(false);
      expect(changes).toHaveBeenCalledExactlyOnceWith('login');
    });
  });
});
