import { Routes } from '@angular/router';
import { HomePageComponent } from './home/home-page.component';
import { LabelsPageComponent } from './labels/labels-page.component';
import { LoginPageComponent } from './session/login-page.component';
import { sessionGuard } from './session/session.guard';
import { SetPageComponent } from './set/set-page.component';

/** `bare`: a screen of its own, without the banner, the sidebar and the player bar (App). */
export const routes: Routes = [
  { path: 'login', component: LoginPageComponent, title: 'Flowkey – log in', data: { bare: true } },
  { path: '', component: HomePageComponent, title: 'Flowkey', canActivate: [sessionGuard] },
  { path: 'labels', component: LabelsPageComponent, title: 'Flowkey – labels', canActivate: [sessionGuard] },
  { path: 'set/:playlistId', component: SetPageComponent, title: 'Flowkey – set', canActivate: [sessionGuard] },
];
