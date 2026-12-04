import { api, send } from '../api.js';
import { $, esc, poster, modal, rowSection } from '../ui.js';

export async function listsPage() {
  const d = await api('/users/me/lists');
  $('#view').innerHTML = `
    <div class="page-head"><h2>Lists</h2><button class="btn" id="newlist">+ New List</button></div>
    ${d.lists.map(l => rowSection(l.listName, l.movies, 'No movies yet.', '#/list/' + l.listID)).join('')}
    ${rowSection('Recently Watched', d.recentlyWatched, 'Review a movie and it will show up here.')}
    ${rowSection('Reviewed', d.reviewed, "You haven't reviewed anything yet.")}`;

  $('#newlist').onclick = () => modal('New List', '<label>List Name:</label><input id="name" maxlength="100">', {
    setup: w => w.querySelector('#name').focus(),
    onOk: async w => {
      await api('/lists', send('POST', { name: w.querySelector('#name').value }));
      listsPage();
    },
  });
}

export async function listDetail(id) {
  const l = await api('/lists/' + id);
  $('#view').innerHTML = `
    <p><a href="#/lists">‹ Lists</a></p>
    <div class="page-head"><h2>${esc(l.listName)}</h2>
      <span>${l.isSystem ? '' : '<button class="btn" id="rename">Rename</button> <button class="btn danger" id="delete">Delete List</button>'}</span>
    </div>
    ${l.movies.length
      ? `<div class="grid">${l.movies.map(m => `<div class="removable">${poster(m)}<button class="x" data-id="${m.movieID}" title="Remove from list">×</button></div>`).join('')}</div>`
      : '<p class="meta">No movies in this list yet. Open a movie and click "Add to List".</p>'}`;

  document.querySelectorAll('.x').forEach(b => b.onclick = async () => {
    await api(`/lists/${id}/movies/${b.dataset.id}`, { method: 'DELETE' });
    listDetail(id);
  });
  if (!l.isSystem) {
    $('#rename').onclick = () => modal('Rename List', `<input id="name" maxlength="100" value="${esc(l.listName)}">`, {
      okText: 'Save',
      setup: w => w.querySelector('#name').select(),
      onOk: async w => { await api('/lists/' + id, send('PATCH', { name: w.querySelector('#name').value })); listDetail(id); },
    });
    $('#delete').onclick = async () => {
      if (!confirm(`Delete the list "${l.listName}"? The movies themselves are not deleted.`)) return;
      await api('/lists/' + id, { method: 'DELETE' });
      location.hash = '#/lists';
    };
  }
}