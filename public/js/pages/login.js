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

  const authParams = new URLSearchParams(location.search);
  if (authParams.has('authError')) {
    const messages = {
      state: 'Sign-in state check failed. Please try again in one tab.',
      provider: 'Google cancelled or rejected the sign-in request.',
      config: 'Google sign-in is not configured on the server.',
      identity: 'Google identity verification failed.',
      account: 'BoxView could not finish setting up your account.',
    };
    const tokenMessages = {
      invalid_client: 'Google rejected the client credentials. Check that the secret matches the OAuth client ID.',
      invalid_grant: 'Google rejected the sign-in code. Try again and verify the registered callback URL.',
      unauthorized_client: 'Google rejected this OAuth client for the sign-in flow.',
      transport_or_server: 'BoxView could not reach the Google token service.',
    };
    const message = authParams.get('authStage') === 'token'
      ? tokenMessages[authParams.get('authDetail')]
      : messages[authParams.get('authStage')];
    $('#login-error').textContent = message || 'Google sign-in failed. Please try again.';
  }
}