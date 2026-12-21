import { About } from '../api/types';

/** What a build that no deploy named answers as its commit (FLOWKEY_COMMIT): the local stack and the local preview. */
const LOCAL = 'local';

/**
 * Where "Source code" in the footer goes: the repository at the commit that runs (`<sourceUrl>/tree/<commit>`; a
 * release's tag works the same), or the repository itself for a local build. A trailing slash of the URL is left out.
 */
export function sourceLink(about: About): string {
  const repository = about.sourceUrl.replace(/\/+$/, '');
  return about.commit === LOCAL ? repository : `${repository}/tree/${about.commit}`;
}
