import 'package:general/src/components/web_view/web_view_routes.dart';
import 'package:general/src/core/index.dart';

/// Whether [uri] is a page of this app's own server: https, and the host and port of [EndPoints.baseURL]. Only such a page may be
/// handed the person's token.
bool isOwnServerPage(Uri uri, {String? baseUrl}) {
  final base = Uri.tryParse(baseUrl ?? EndPoints.baseURL);
  if (base == null || base.host.isEmpty || !uri.isScheme('https') || uri.host.isEmpty) return false;
  return uri.host.toLowerCase() == base.host.toLowerCase() && uri.port == (base.hasPort ? base.port : 443);
}

/// The server page [url] told which look the app has: `theme=light|dark` and `lang=<code>`, added only when the link is not carrying them.
/// Only a page of this app's own server is touched; any other link comes back as it is.
String withAppLook(String url, {String? baseUrl, bool? dark, String? lang}) {
  final uri = Uri.tryParse(url);
  if (uri == null || !isOwnServerPage(uri, baseUrl: baseUrl)) return url;
  final params = Map<String, String?>.from(uri.queryParameters)
    ..putIfAbsent('theme', () => (dark ?? AppThemeMode.isDark) ? 'dark' : 'light')
    ..putIfAbsent('lang', () => lang ?? AppLanguage.code);
  return uri.replace(queryParameters: params).toString();
}

/// The event page [url] with the session the page needs added to its query: token, language, API base and storage bucket.
/// A page of another host (or over plain http) gets none of it, and opens as it is.
String eventPageUrl(String url, {String? baseUrl}) {
  final originalUri = Uri.parse(url);
  if (!isOwnServerPage(originalUri, baseUrl: baseUrl)) return url;
  final params = Map<String, String?>.from(originalUri.queryParameters)
    ..putIfAbsent('token', () => Methods.getUserToken())
    ..putIfAbsent('lang', () => AppLanguage.code)
    ..putIfAbsent('base_url', () => EndPoints.baseURL)
    ..putIfAbsent('bucket_name', () => EndPoints.storageURL);
  return withAppLook(originalUri.replace(queryParameters: params).toString(), baseUrl: baseUrl);
}

/// What a winner push does: opens the event page the push carries, and stays
/// where it is when the push has no link.
void openEventPush(NavigatorState nav, Map<String, dynamic> data, {String? baseUrl}) {
  final url = data['url']?.toString();
  if (url == null || url.isEmpty) return;
  nav.pushNamed(
    WebViewRoutes.page,
    arguments: {'url': eventPageUrl(url, baseUrl: baseUrl), 'type': 'events'},
  );
}

/// Opens an event's H5 page (`GeneralRole.url`, set in the panel) with the
/// session the page needs. An unset link says so instead of doing nothing.
void openEventPage(BuildContext context, String? url) {
  if (!context.mounted) return;
  if (url == null || url.isEmpty) {
    AppToast.error(context, StringManager.notAvailable.tr());
    return;
  }
  Navigator.pushNamed(
    context,
    WebViewRoutes.page,
    arguments: {'url': eventPageUrl(url), 'type': 'events'},
  );
}
