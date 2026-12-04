import { api, send } from '../api.js';
import { $, esc, art, debounce, starInput, openListPicker } from '../ui.js';

export async function addFilm() {
  $('#view').innerHTML = `
    <h2>Add a Film</h2>
    <div class="searchbar"><input id="q" placeholder="Title..."></div>
    <div id="list"></div>`;
  const run = async () => {
    const list = await api('/movies?limit=20&q=' + encodeURIComponent($('#q').value.trim()));
    $('#list').innerHTML = list.map(m => `
      <a class="card" style="display:block;text-decoration:none;color:inherit" href="#/review/${m.movieID}">
        ${esc(m.title)} <span class="meta">${m.yearReleased ?? ''} · ${esc(m.directors.join(', '))}</span>
      </a>`).join('') || '<p>No matches.</p>';
  };
  $('#q').addEventListener('input', debounce(run));
  $('#q').focus();
  run();
}

export async function reviewForm(id) {
  const [m, reviews] = await Promise.all([api('/movies/' + id), api(`/movies/${id}/reviews`)]);
  const mine = reviews.find(r => r.isMine);
  let rating = mine ? mine.rating : 0;

  $('#view').innerHTML = `
    <div class="detail">
      <div class="poster">${art(m)}</div>
      <div class="info">
        <h2>${mine ? 'Update' : 'Add'} a Review</h2>
        <h3>${esc(m.title)} <span class="meta">${m.yearReleased ?? ''}</span></h3>
        <p class="meta">Date Watched: ${new Date().toLocaleDateString([], { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}</p>
        <p>Rating: <span id="starbox"></span></p>
        <p><button class="btn" id="addlist" type="button">Add to List</button></p>
        <textarea id="comment" maxlength="2000" placeholder="Add review..."></textarea>
        <p id="msg" class="error"></p>
        <button class="btn" id="save">${mine ? 'Update Review' : 'Add Review'}</button>
        ${mine ? '<button class="btn danger" id="del">Delete Review</button>' : ''}
      </div>
    </div>`;

  $('#comment').value = mine?.comment || '';
  $('#starbox').appendChild(starInput(rating, v => (rating = v)));
  $('#addlist').onclick = () => openListPicker(id);

  $('#save').onclick = async () => {
    if (!rating) { $('#msg').textContent = 'Please choose a rating.'; return; }
    try {
      await api(`/movies/${id}/reviews`, send('POST', { rating, comment: $('#comment').value }));
      location.hash = '#/movie/' + id;
    } catch (e) { $('#msg').textContent = e.message; }
  };
  if (mine) $('#del').onclick = async () => {
    if (!confirm('Delete your review?')) return;
    await api('/reviews/' + mine.reviewID, { method: 'DELETE' });
    location.hash = '#/movie/' + id;
  };
}