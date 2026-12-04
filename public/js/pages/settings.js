import { api, send } from '../api.js';
import { $, esc, avatar } from '../ui.js';

export async function settings() {
  const u = await api('/users/me');
  const field = (id, label, value, extra = '') =>
    `<label for="${id}">${label}</label><input id="${id}" value="${esc(value)}" ${extra}>`;
  $('#view').innerHTML = `
    <h2>Settings</h2>
    <div class="settings">
      <h3>Public profile</h3>
      <div class="pic">${avatar(u, 'lg')}
        <div><button class="btn" id="chpic">Change Picture</button>
             <button class="btn danger" id="delpic">Delete Picture</button></div></div>
      ${field('username', 'Username', u.username, 'maxlength="50"')}
      <div class="two">
        <div>${field('firstName', 'First Name', u.firstName, 'maxlength="150"')}</div>
        <div>${field('lastName', 'Last Name', u.lastName || '', 'maxlength="150"')}</div>
      </div>
      <label for="bio">About Me</label>
      <textarea id="bio" maxlength="250">${esc(u.bio || '')}</textarea>

      <h3>Private information</h3>
      ${field('email', 'Email', u.email, 'type="email" maxlength="255"')}
      ${field('phoneNumber', 'Phone Number', u.phoneNumber || '', 'maxlength="50"')}
      ${field('birthday', 'Birthday', u.birthday || '', 'type="date"')}

      <p id="msg"></p>
      <button class="btn" id="save">Save Changes</button>
      <button class="btn danger" id="delacct">Delete Account</button>
    </div>`;

  const say = (text, ok) => { $('#msg').className = ok ? 'ok' : 'error'; $('#msg').textContent = text; };

  $('#save').onclick = async () => {
    const body = {};
    ['username', 'firstName', 'lastName', 'bio', 'email', 'phoneNumber', 'birthday']
      .forEach(k => (body[k] = $('#' + k).value.trim()));
    try { await api('/users/me', send('PATCH', body)); say('Saved!', true); }
    catch (e) { say(e.message, false); }
  };

  $('#chpic').onclick = async () => {
    const url = prompt('Paste a link to an image (https://...)');
    if (!url) return;
    try { await api('/users/me', send('PATCH', { profilePictureURL: url })); settings(); }
    catch (e) { say(e.message, false); }
  };
  $('#delpic').onclick = async () => {
    await api('/users/me', send('PATCH', { profilePictureURL: '' }));
    settings();
  };

  $('#delacct').onclick = async () => {
    if (!confirm('Delete your account permanently? This removes your reviews, lists, and follows.')) return;
    await api('/users/me', { method: 'DELETE' });
    $('#view').innerHTML = '<h2>Account deleted</h2><p>Your account and its data were removed. (Demo data resets when you restart the server.)</p>';
  };
}