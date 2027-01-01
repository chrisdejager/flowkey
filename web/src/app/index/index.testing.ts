import { IndexStatus } from '../api/types';

/** No key/BPM lookup on its way, as GET /api/index says it. */
export const IDLE: IndexStatus['lookup'] = { state: 'idle', resumesAt: null };
