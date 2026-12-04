import { TestBed } from '@angular/core/testing';
import { MAT_DIALOG_DATA, MatDialogRef } from '@angular/material/dialog';
import { provideNoopAnimations } from '@angular/platform-browser/animations';
import { SubscriberAccessDialogComponent, SubscriberAccessDialogData } from './subscriber-access-dialog.component';

describe('Subscriber access notice', () => {
  function open(data: SubscriberAccessDialogData) {
    const close = vi.fn();
    TestBed.configureTestingModule({
      providers: [
        provideNoopAnimations(),
        { provide: MAT_DIALOG_DATA, useValue: data },
        { provide: MatDialogRef, useValue: { close } },
      ],
    });
    const fixture = TestBed.createComponent(SubscriberAccessDialogComponent);
    fixture.detectChanges();
    return { notice: fixture.nativeElement as HTMLElement, close };
  }

  it('explains the subscriber restriction when no custom message is supplied', () => {
    const { notice, close } = open({});

    expect(notice.querySelector('h2')?.textContent?.trim()).toBe('Contenido exclusivo para suscriptores');
    expect(notice.querySelector('p')?.textContent).toContain('Inicie sesión con una cuenta suscriptora');
    const dismiss = notice.querySelector('button')!;
    expect(dismiss.textContent?.trim()).toBe('Entendido');
    dismiss.click();
    expect(close).toHaveBeenCalledExactlyOnceWith();
  });

  it('renders the specific restriction returned by the publication flow', () => {
    const data = { title: 'Reporte restringido', message: 'Este reporte requiere una suscripción.', icon: 'workspace_premium', closeText: 'Volver' };
    const { notice } = open(data);

    expect(notice.querySelector('h2')?.textContent?.trim()).toBe(data.title);
    expect(notice.querySelector('p')?.textContent?.trim()).toBe(data.message);
    expect(notice.querySelector('mat-icon')?.textContent?.trim()).toBe(data.icon);
    expect(notice.querySelector('button')?.textContent?.trim()).toBe(data.closeText);
  });
});
