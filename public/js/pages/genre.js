import { api } from '../api.js';
import { $, esc, poster } from '../ui.js';

export async function genrePage(encodedGenre) {
  const genre = decodeURIComponent(encodedGenre);
  const movies = await api(`/movies?limit=100&genre=${encodeURIComponent(genre)}`);
  $('#view').innerHTML = `
    <p><a href="#/discover">‹ Discover</a></p>
    <h2>${esc(genre)} Movies</h2>
    ${movies.length
      ? `<div class="grid">${movies.map(poster).join('')}</div>`
      : '<p class="meta">No movies found.</p>'}`;
}
