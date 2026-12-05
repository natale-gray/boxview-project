import { api } from '../api.js';
import { $, poster } from '../ui.js';

export async function topRated() {
  const movies = await api('/movies?limit=100');
  $('#view').innerHTML = `
    <p><a href="#/discover">‹ Discover</a></p>
    <h2>Top Rated Movies</h2>
    ${movies.length
      ? `<div class="grid">${movies.map(poster).join('')}</div>`
      : '<p class="meta">No movies found.</p>'}`;
}
