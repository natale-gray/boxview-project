import { api } from '../api.js';
import { $, esc, avatar } from '../ui.js';

const userCard = u => `
  <div class="card user-card">
    ${avatar(u)}
    <div class="grow">
      <a href="#/user/${u.personID}"><b>${esc(u.username)}</b></a>
      <p class="bio">${esc(u.bio || '')}</p>
    </div>
    ${u.isMe
      ? '<span class="meta">You</span>'
      : `<button class="btn follow-btn" data-id="${u.personID}" data-following="${u.isFollowing}">
           ${u.isFollowing ? 'Following ✓' : 'Follow'}</button>`}
  </div>`;

export async function connections(id = 'me', tab = 'followers') {
  const [u, list] = await Promise.all([api('/users/' + id), api(`/users/${id}/${tab}`)]);
  const base = '#/connections/' + u.personID;
  const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`;

  $('#view').innerHTML = `
    <p><a href="${u.isMe ? '#/profile' : '#/user/' + u.personID}">‹ ${u.isMe ? 'My profile' : esc(u.username)}</a></p>
    <h2>View Connections</h2>
    <div class="tabs conn-tabs">
      <a class="btn tab ${tab === 'followers' ? 'active' : ''}" href="${base}/followers">${plural(u.followers, 'Follower')}</a>
      <a class="btn tab ${tab === 'following' ? 'active' : ''}" href="${base}/following">${u.following} Following</a>
    </div>
    ${list.length
      ? `<div class="user-grid">${list.map(userCard).join('')}</div>`
      : `<p class="meta">${tab === 'followers' ? 'No followers yet.' : 'Not following anyone yet.'}</p>`}`;

  document.querySelectorAll('.follow-btn').forEach(b => b.onclick = async () => {
    await api(`/users/${b.dataset.id}/follow`, { method: b.dataset.following === 'true' ? 'DELETE' : 'POST' });
    connections(id, tab); 
  });
}