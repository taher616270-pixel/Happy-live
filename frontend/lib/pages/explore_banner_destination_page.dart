import 'package:flutter/material.dart';
import 'package:happy_live/widgets/happy_network_image.dart';
import 'package:happy_live/widgets/tgparty_skin.dart';
import 'explore_banner_webview.dart';

class ExploreBannerDestinationPage extends StatelessWidget {
  const ExploreBannerDestinationPage({super.key, required this.banner});

  final Map<String, dynamic> banner;

  @override
  Widget build(BuildContext context) {
    final type = (banner['destinationType'] ?? 'none').toString();
    final title =
        (banner['destinationTitle'] ?? banner['title'] ?? 'التفاصيل').toString();
    final description = (banner['description'] ?? '').toString().trim();
    final url = (banner['destinationUrl'] ?? '').toString().trim();
    final imageUrl = (banner['imageUrl'] ?? '').toString().trim();
    final isWeb = (type == 'vip' || type == 'url') && url.startsWith('https://');
    final isRules = type == 'rules';

    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: TgPartyPalette.background,
        appBar: AppBar(
          title: Text(
            title,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              color: TgPartyPalette.text,
              fontSize: 16,
              fontWeight: FontWeight.w800,
            ),
          ),
          centerTitle: true,
          backgroundColor: TgPartyPalette.backgroundRaised,
          foregroundColor: TgPartyPalette.text,
          surfaceTintColor: Colors.transparent,
          elevation: 0,
          iconTheme: const IconThemeData(color: TgPartyPalette.text),
          bottom: const PreferredSize(
            preferredSize: Size.fromHeight(1),
            child: Divider(height: 1, thickness: 1, color: TgPartyPalette.border),
          ),
        ),
        body: isWeb
            ? ExploreBannerWebView(url: url)
            : _BannerContent(
                title: title,
                description: description,
                imageUrl: imageUrl,
                isRules: isRules,
              ),
      ),
    );
  }
}

class _BannerContent extends StatelessWidget {
  const _BannerContent({
    required this.title,
    required this.description,
    required this.imageUrl,
    required this.isRules,
  });

  final String title;
  final String description;
  final String imageUrl;
  final bool isRules;

  @override
  Widget build(BuildContext context) {
    final fallback = isRules
        ? 'لم تتم إضافة نص القوانين لهذا البانر بعد.'
        : 'سيتم إضافة تفاصيل هذا الحدث من لوحة الإدارة.';

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 18, 16, 28),
      children: [
        if (imageUrl.startsWith('https://')) ...[
          ClipRRect(
            borderRadius: BorderRadius.circular(20),
            child: AspectRatio(
              aspectRatio: 16 / 7,
              child: HappyNetworkImage(imageUrl),
            ),
          ),
          const SizedBox(height: 18),
        ],
        TgPartyCard(
          padding: const EdgeInsets.fromLTRB(18, 20, 18, 22),
          radius: 22,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      gradient: TgPartyPalette.accentGradient,
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Icon(
                      isRules ? Icons.gavel_rounded : Icons.campaign_rounded,
                      color: Colors.white,
                      size: 21,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Text(
                      title,
                      style: const TextStyle(
                        color: TgPartyPalette.text,
                        fontSize: 19,
                        height: 1.4,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 18),
              Container(
                height: 1,
                color: TgPartyPalette.border,
              ),
              const SizedBox(height: 16),
              Text(
                description.isEmpty ? fallback : description,
                style: const TextStyle(
                  color: TgPartyPalette.textSecondary,
                  fontSize: 14,
                  height: 1.9,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
