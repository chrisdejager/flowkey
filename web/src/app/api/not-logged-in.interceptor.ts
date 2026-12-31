import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { errorCodeOf } from './request-id';

/**
 * Any call answered with 401 not_logged_in (the DJ's session and remember-me cookie are gone, JsonEntryPoint) sends the
 * DJ to the login screen. The failure still reaches the caller, so no store keeps waiting.
 */
export const notLoggedInInterceptor: HttpInterceptorFn = (request, next) => {
  const router = inject(Router);
  return next(request).pipe(
    catchError((failure: unknown) => {
      if (failure instanceof HttpErrorResponse && failure.status === 401 && errorCodeOf(failure) === 'not_logged_in') {
        void router.navigateByUrl('/login');
      }
      return throwError(() => failure);
    }),
  );
};
