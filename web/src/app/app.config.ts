import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { ApplicationConfig, provideBrowserGlobalErrorListeners } from '@angular/core';
import { RouteReuseStrategy, provideRouter, withComponentInputBinding } from '@angular/router';
import { notLoggedInInterceptor } from './api/not-logged-in.interceptor';
import { routes } from './app.routes';
import { ParamsRouteReuseStrategy } from './route-reuse';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(routes, withComponentInputBinding()),
    { provide: RouteReuseStrategy, useClass: ParamsRouteReuseStrategy },
    provideHttpClient(withInterceptors([notLoggedInInterceptor])),
  ],
};
