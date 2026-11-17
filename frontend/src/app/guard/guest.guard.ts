import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map } from 'rxjs';
import { AuthService } from '../services/auth.service';

/** Login y registro: si ya hay sesión, va directo al panel. */
export const guestGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  return auth.loadUser().pipe(map((user) => (user ? router.createUrlTree(['/panel']) : true)));
};
