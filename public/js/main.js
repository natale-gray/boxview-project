import { $, esc } from './ui.js';
import { login } from './pages/login.js?v=oauth-token-detail-20261206';
import { discover } from './pages/discover.js';
import { topRated } from './pages/top-rated.js';
import { genrePage } from './pages/genre.js';
import { search } from './pages/search.js';
import { movie } from './pages/movie.js';
import { addFilm, reviewForm } from './pages/review.js';
import { listsPage, listDetail } from './pages/lists.js';
import { profile } from './pages/profile.js';
import { settings } from './pages/settings.js';
import { connections } from './pages/connections.js';
import { tonight } from './pages/tonight.js';

const routes = [
  [/^#\/home$/, login],
  [/^#\/discover$/, discover],
  [/^#\/top-rated$/, topRated],
  [/^#\/genre\/([^/]+)$/, genrePage],
  [/^#\/search$/, search],
  [/^#\/movie\/(\d+)$/, movie],
  [/^#\/add$/, addFilm],
  [/^#\/review\/(\d+)$/, reviewForm],
  [/^#\/lists$/, listsPage],
  [/^#\/list\/(\d+)$/, listDetail],
  [/^#\/profile$/, () => profile('me')],
  [/^#\/user\/(\d+)$/, profile],
  [/^#\/settings$/, settings],
  [/^#\/connections(?:\/(\d+))?(?:\/(followers|following))?$/, connections],
  [/^#\/tonight$/, tonight],
];

async function render() {
  const h = location.hash || '#/discover';
  document.body.classList.toggle('home-page', h === '#/home');
  document.querySelectorAll('.nav nav a').forEach(a => a.classList.toggle('active', a.getAttribute('href') === h));
  for (const [re, fn] of routes) {
    const match = h.match(re);
    if (match) {
      try { await fn(...match.slice(1)); }
      catch (e) {
        const message = esc(e.message);
        const homeLink = e.message === 'Please sign in to continue'
          ? ' <a href="#/home">Go to the home page</a>.'
          : '';
        $('#view').innerHTML = `<p class="error">${message}${homeLink}</p>`;
      }
      return;
    }
  }
  $('#view').innerHTML = '<p>Page not found.</p>';
}
window.addEventListener('hashchange', render);
render();