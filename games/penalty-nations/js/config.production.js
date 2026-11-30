/* Penalty Nations Cup production API configuration.
 * The Happy Live host must set window.PNC_JWT after exchanging its game
 * session for a short-lived server JWT. Optionally set window.PNC_API_BASE_URL
 * when the production API is hosted on a different origin.
 */
(function () {
  'use strict';

  function createIdempotencyKey() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    var bytes = new Uint8Array(16);
    if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') {
      throw new Error('SECURE_RANDOM_UNAVAILABLE');
    }
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes, function (value) {
      return value.toString(16).padStart(2, '0');
    }).join('');
  }

  window.PNC_PRODUCTION_CONFIG = {
    mode: 'real',
    api: {
      baseUrl: (window.PNC_API_BASE_URL || 'https://happy-live-api.taher616270.workers.dev/api/v1/game/penalty-nations/api').replace(/\/+$/, ''),
      paths: {
        refresh: '/session/refresh',
        start: '/round/start',
        shot: '/shot',
        settle: '/settle',
        balance: '/balance',
        active: '/round/active'
      },
      credentials: 'omit',
      headers: function () {
        var token = window.PNC_JWT;
        if (typeof token !== 'string' || !token.trim()) {
          throw new Error('PENALTY_NATIONS_JWT_REQUIRED');
        }
        return {
          Authorization: 'Bearer ' + token,
          'Idempotency-Key': createIdempotencyKey()
        };
      }
    }
  };
})();
