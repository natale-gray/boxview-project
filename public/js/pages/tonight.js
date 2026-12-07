import { api } from '../api.js';
import { $, esc, art, stars } from '../ui.js';

const PERSONAL = '__personal__';

function favoriteGenre(reviews) {
  const counts = new Map();

  for (const review of reviews) {
    if (Number(review.rating) < 4) continue;

    for (const genre of new Set(review.genres || [])) {
      counts.set(genre, (counts.get(genre) || 0) + 1);
    }
  }

  return [...counts.entries()]
    .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]))[0]?.[0] || null;
}

function shuffle(items) {
  const result = [...items];

  for (let i = result.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [result[i], result[j]] = [result[j], result[i]];
  }

  return result;
}

function renderMovie(movie) {
  const rating = Number(movie.averageRating);
  const genres = (movie.genres || []).map(esc).join(' · ');

  return `
    <article class="tonight-card">
      <a class="tonight-poster" href="#/movie/${movie.movieID}">
        ${art(movie)}
      </a>
      <div class="tonight-info">
        <h3><a href="#/movie/${movie.movieID}">${esc(movie.title)}</a></h3>
        <p class="meta">${movie.yearReleased ?? ''}${genres ? ` · ${genres}` : ''}</p>
        <p>${stars(rating)} <span class="meta">${rating.toFixed(2)}</span></p>
        <a class="btn" href="#/movie/${movie.movieID}">See movie</a>
      </div>
    </article>`;
}

export async function tonight() {
  $('#view').innerHTML = `
    <section class="tonight-page">
      <a class="tonight-back" href="#/discover"> Discover</a>
      <h2>YOUR NEXT MOVIE</h2>
      
      <div class="tonight-filter">
        <label for="tonight-genre">Show me</label>
        <select id="tonight-genre" aria-label="Filter movie picks by genre"></select>
        <button class="btn" id="tonight-refresh" type="button">Shuffle</button>
      </div>

      <div id="tonight-results" aria-live="polite"></div>
    </section>`;

  const [reviews, genres] = await Promise.all([
    api('/users/me/reviews'),
    api('/genres'),
  ]);

  const personalGenre = favoriteGenre(reviews);
  const reviewedIDs = new Set(reviews.map(review => Number(review.movieID)));
  const select = $('#tonight-genre');

  select.innerHTML = `
    <option value="${PERSONAL}">${personalGenre
      ? `Genre · ${esc(personalGenre)}`
      : 'Genre'}</option>
    <option value="">Any genre</option>
    ${genres.map(genre => `<option value="${esc(genre)}">${esc(genre)}</option>`).join('')}`;

  let requestID = 0;

  const loadPicks = async () => {
    const currentRequest = ++requestID;
    const mode = select.value;
    const genre = mode === PERSONAL ? personalGenre : mode;
    const query = genre
      ? `/movies?limit=100&genre=${encodeURIComponent(genre)}`
      : '/movies?limit=100';

    let movies = await api(query);
    let picks = movies.filter(movie =>
      !reviewedIDs.has(Number(movie.movieID)) &&
      Number.isFinite(Number(movie.averageRating)) &&
      Number(movie.averageRating) > 0
    );

    if (mode === PERSONAL && genre && picks.length === 0) {
      movies = await api('/movies?limit=100');
      picks = movies.filter(movie =>
        !reviewedIDs.has(Number(movie.movieID)) &&
        Number.isFinite(Number(movie.averageRating)) &&
        Number(movie.averageRating) > 0
      );
    }

    if (currentRequest !== requestID) return;

    if (!picks.length) {
      $('#tonight-results').innerHTML = `
        <p class="meta">No matching, highly rated unwatched movies found.</p>
        <a class="btn" href="#/discover">Explore the catalog</a>`;
      return;
    }

    const shortlist = shuffle(picks.slice(0, 20)).slice(0, 3);
    $('#tonight-results').innerHTML = `
      <div class="tonight-grid">
        ${shortlist.map(movie => renderMovie(movie)).join('')}
      </div>`;
  };

  select.onchange = loadPicks;
  $('#tonight-refresh').onclick = loadPicks;
  await loadPicks();
}