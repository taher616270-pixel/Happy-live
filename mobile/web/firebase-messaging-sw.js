// Firebase Cloud Messaging service worker for web push.
//
// DEPLOY STEP (required before web push can work): fill FIREBASE_CONFIG
// with the same web section the panel serves at /api/firebase-config
// (apiKey, authDomain, projectId, storageBucket, messagingSenderId, appId),
// and build with --dart-define=FIREBASE_VAPID_KEY=<the project's VAPID key>.
// Until then this worker registers but shows nothing, and the app itself
// keeps web push off when no VAPID key was compiled in.
const FIREBASE_CONFIG = {
  apiKey: '',
  authDomain: '',
  projectId: '',
  storageBucket: '',
  messagingSenderId: '',
  appId: '',
};

if (FIREBASE_CONFIG.apiKey) {
  importScripts(
    'https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js'
  );
  importScripts(
    'https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js'
  );
  firebase.initializeApp(FIREBASE_CONFIG);
  const messaging = firebase.messaging();
  messaging.onBackgroundMessage((payload) => {
    const title =
      (payload.notification && payload.notification.title) || 'Happy Live';
    const body =
      (payload.notification && payload.notification.body) || '';
    self.registration.showNotification(title, { body, data: payload.data });
  });
}
