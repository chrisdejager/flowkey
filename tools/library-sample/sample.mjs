// fixtures/library-sample is the library of this seed: change the seed or the generator, then run make library-sample.
import { libraryFiles } from './files.mjs';
import { buildLibrary } from './library.mjs';

export const SEED = 20261220;

export const sampleFiles = () => libraryFiles(buildLibrary(SEED));
