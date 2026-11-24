import { Routes } from '@angular/router';
import { LabelsPageComponent } from './labels/labels-page.component';
import { PlaylistPickerComponent } from './playlists/playlist-picker.component';
import { SetPageComponent } from './set/set-page.component';

export const routes: Routes = [
  { path: '', component: PlaylistPickerComponent, title: 'Flowkey' },
  { path: 'labels', component: LabelsPageComponent, title: 'Flowkey – labels' },
  { path: 'set/:playlistId', component: SetPageComponent, title: 'Flowkey – set' },
];
