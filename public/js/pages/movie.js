import { api } from '../api.js';
import { $, esc, art, stars, reviewCard, openListPicker } from '../ui.js';

export async function movie(id) {
  const [m, reviews] = await Promise.all([api('/movies/' + id), api(`/movies/${id}/reviews`)]);
  const mine = reviews.find(r => r.isMine);
  const others = reviews.filter(r => !r.isMine);
  $('#view').innerHTML = `
    <div class="detail">
      <div class="poster">${art(m)}</div>
      <div class="info">
        <div class="page-head"><h2>${esc(m.title)} <span class="meta">${m.yearReleased ?? ''}</span></h2>
          <button class="btn" id="addlist">+ Add to List</button></div>
        <p><b>Directors</b> ${esc(m.directors.join(', '))}<br>
           <b>Genre</b> ${esc(m.genres.join(', '))}<br>
           <b>Cast</b> ${esc(m.cast.join(', '))}</p>
        <p><b>Synopsis</b><br>${esc(m.synopsis)}</p>
        <p><b>Rating</b> ${stars(m.averageRating ?? 0)}
           <span class="meta">${m.averageRating != null ? m.averageRating.toFixed(2) : 'No ratings yet'}</span></p>
        <h3>My Review</h3>
        ${mine
          ? reviewCard(mine) + `<a class="btn" href="#/review/${id}">Update Review</a> <button class="btn danger" id="del">Delete Review</button>`
          : `<a class="btn" href="#/review/${id}">Add Review</a>`}
      </div>
    </div>
    <h3>Reviews</h3>
    ${others.length ? others.map(reviewCard).join('') : '<p class="meta">No reviews yet.</p>'}`;

  $('#addlist').onclick = () => openListPicker(id);
  if (mine) $('#del').onclick = async () => {
    if (!confirm('Delete your review?')) return;
    await api('/reviews/' + mine.reviewID, { method: 'DELETE' });
    movie(id);
  };
}