import { api } from '../api.js';
import { $, poster } from '../ui.js';

export async function discover() {
  $('#view').innerHTML = `
    <div class="discover-heading">
      <h2>Discover</h2>
      <a class="btn tonight-cta" href="#/tonight">Struggling to decide?</a>
    </div>
    <div id="rows"></div>`;

  const genres = ['Comedy', 'Action', 'Romance'];
  const [topRated, ...genreMovies] = await Promise.all([
    api('/movies?limit=20'),
    ...genres.map(genre => api(`/movies?limit=20&genre=${encodeURIComponent(genre)}`)),
  ]);
  $('#rows').innerHTML = `
    <h3>Top Rated <a class="see-all" href="#/top-rated">See all</a></h3>
    <div class="row">${topRated.map(poster).join('')}</div>
    ${genres.map((genre, i) => `
      <h3>${genre} <a class="see-all" href="#/genre/${encodeURIComponent(genre)}">See all</a></h3>
      <div class="row">${genreMovies[i].map(poster).join('')}</div>`).join('')}`;
  
  document.querySelectorAll('#rows .poster img').forEach(image => {
    image.addEventListener('error', () => {
      image.closest('.poster')?.remove();
    }, { once: true });
  });
}