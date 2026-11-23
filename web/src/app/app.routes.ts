import { Routes } from '@angular/router';
import { PlaylistPickerComponent } from './playlists/playlist-picker.component';
import { SetPageComponent } from './set/set-page.component';

export const routes: Routes = [
  { path: '', component: PlaylistPickerComponent, title: 'Flowkey' },
  { path: 'set/:playlistId', component: SetPageComponent, title: 'Flowkey – set' },
];
