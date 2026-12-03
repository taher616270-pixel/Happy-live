import 'package:general/src/components/web_view/open_event_page.dart';
import 'package:general/src/components/web_view/web_view_routes.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/banners_strings.dart';
import 'package:general/src/features/banners/domain/entities/carousel_entity.dart';
import 'package:url_launcher/url_launcher.dart';

/// A link a banner may open: http or https with a host. Anything else the panel or the server let through (javascript:, intent:, file:) is no link.
Uri? safeBannerUri(String? url) {
  final uri = Uri.tryParse((url ?? '').trim());
  if (uri == null || !uri.hasAuthority || uri.host.isEmpty) return null;
  return (uri.scheme == 'http' || uri.scheme == 'https') ? uri : null;
}

/// A chat link (WhatsApp) opens in the app that handles it, not in the web view.
bool isBannerChatLink(Uri uri) => uri.host == 'wa.me' || uri.host == 'whatsapp.com' || uri.host.endsWith('.whatsapp.com');

/// Opens a banner's chat link (WhatsApp) in the app that handles it; a phone without that app is told so.
Future<void> openBannerChatLink(BuildContext context, String url) async {
  final uri = safeBannerUri(url);
  final opened = uri != null && await canLaunchUrl(uri) && await launchUrl(uri, mode: LaunchMode.externalApplication);
  if (!opened && context.mounted) {
    AppToast.error(context, BannersStrings.chatAppMissing.tr());
  }
}

/// What a tap on a banner does, for every placement: a link opens in the web view (a chat link in its app),
/// an event opens its page, a plain banner does nothing.
Future<void> openBanner(BuildContext context, CarouselEntity item) async {
  switch (item.type) {
    case 'link':
      final uri = safeBannerUri(item.url);
      if (uri == null) return;
      if (isBannerChatLink(uri)) return openBannerChatLink(context, uri.toString());
      if (context.mounted) {
        Navigator.pushNamed(context, WebViewRoutes.page, arguments: {'url': uri.toString(), 'type': 'events'});
      }
    case 'event':
      final uri = safeBannerUri(item.url);
      if (uri == null) return openEventPage(context, null);
      openEventPage(context, uri.toString());
  }
}
