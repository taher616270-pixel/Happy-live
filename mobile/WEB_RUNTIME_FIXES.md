# Flutter Web runtime fixes

- Splash platform detection is guarded by kIsWeb.
- Layout platform detection is guarded by kIsWeb.
- Deferred feature registration failures are logged and cannot prevent runApp().
- The Flutter web build remains responsible for producing build/web.
