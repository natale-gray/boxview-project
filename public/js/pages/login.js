import { $ } from '../ui.js';
import { apiUrl } from '../api.js';

export function login() {
  $('#view').innerHTML = `
    <div class="login-content">
      <h1>BoxView</h1>
      <a class="btn discover-action" href="#/discover">Discover</a>
      <a class="btn login-action" href="${apiUrl('/auth/google/start')}">Sign Up or Log In</a>
      <p id="login-error" class="error" role="alert"></p>
    </div>`;

  if (new URLSearchParams(location.search).has('authError'))
    $('#login-error').textContent = 'Google sign-in was cancelled or failed. Please try again.';
}