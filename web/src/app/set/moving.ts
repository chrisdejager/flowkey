import { PlaylistDetail } from '../api/types';

/** One track goes from a position to another; both count from 0, and `to` is where it ends. */
export interface Move {
  readonly from: number;
  readonly to: number;
}

/** How close to an edge of the list, inside it, a drag scrolls it: room enough for a finger, also in the low list of a phone on its side. */
const EDGE_PX = 40;
/** How far outside the list, as a part of its height: up to there the CDK still finds a new place for the track. */
const OUTSIDE = 0.05;

/** Which way the list scrolls while the DJ drags at this height on the screen: -1 up, 1 down, 0 not. */
export function edgeScroll(y: number, { top, bottom }: { readonly top: number; readonly bottom: number }): -1 | 0 | 1 {
  const outside = (bottom - top) * OUTSIDE;
  if (y < top - outside || y > bottom + outside) {
    return 0;
  }
  return y < top + EDGE_PX ? -1 : y > bottom - EDGE_PX ? 1 : 0;
}

/** The list with the one at `from` at `to`; those in between moved one place. Pure, as the rest here. */
export function moved<T>(list: readonly T[], { from, to }: Move): readonly T[] {
  const rest = list.filter((_, position) => position !== from);
  return [...rest.slice(0, to), ...list.slice(from, from + 1), ...rest.slice(to)];
}

/** Where the one at `position` is after the move. */
export function positionAfter(position: number, move: Move): number {
  return movedPositions(position, move).indexOf(position);
}

/** Where the one that is at `position` after the move was before it. */
export function positionBefore(position: number, { from, to }: Move): number {
  return positionAfter(position, { from: to, to: from });
}

/** The positions of a list that is long enough for these, in the order the move gives them. */
function movedPositions(position: number, move: Move): readonly number[] {
  return moved([...Array(Math.max(position, move.from, move.to) + 1).keys()], move);
}

/** The playlist with one of its tracks moved. For a playlist the DJ may change: it has no other entries, so both positions of an item are the same. */
export function withMove(playlist: PlaylistDetail, move: Move): PlaylistDetail {
  return { ...playlist, items: moved(playlist.items, move).map((item, position) => ({ ...item, position, sourcePosition: position })) };
}
