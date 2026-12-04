import { api } from '../api.js';
import { $, esc, debounce, poster } from '../ui.js';

export async function search() {
  const genres = await api('/genres');
  $('#view').innerHTML = `
    <h2>Search</h2>
    <div class="searchbar">
      <input id="q" placeholder="Search by title">
      <button class="btn" id="toggle">Filter ▾</button>
    </div>
    <div id="filters" class="filters hidden">
      <select id="genre"><option value="">Any genre</option>${genres.map(g => `<option>${esc(g)}</option>`).join('')}</select>
      <input id="year" type="number" placeholder="Release year">
      <input id="actor" placeholder="Actor">
      <input id="director" placeholder="Director">
    </div>
    <div id="results" class="grid"></div>`;

  const run = async () => {
    const p = new URLSearchParams({ limit: 60 });
    for (const k of ['q', 'genre', 'year', 'actor', 'director']) {
      const v = $('#' + k).value.trim();
      if (v) p.set(k, v);
    }
    const list = await api('/movies?' + p);
    $('#results').innerHTML = list.length ? list.map(poster).join('') : '<p>No movies found.</p>';
  };
  const go = debounce(run);
  ['q', 'genre', 'year', 'actor', 'director'].forEach(k => $('#' + k).addEventListener('input', go));
  $('#toggle').onclick = () => $('#filters').classList.toggle('hidden');
  run();
}