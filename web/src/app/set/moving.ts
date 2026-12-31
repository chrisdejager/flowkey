import { PlaylistDetail } from '../api/types';

/** One track goes from a position to another; both count from 0, and `to` is where it ends. */
export interface Move {
  readonly from: number;
  readonly to: number;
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

/** The playlist with one of its tracks moved. For a playlist she may change: it has no other entries, so both positions of an item are the same. */
export function withMove(playlist: PlaylistDetail, move: Move): PlaylistDetail {
  return { ...playlist, items: moved(playlist.items, move).map((item, position) => ({ ...item, position, sourcePosition: position })) };
}
