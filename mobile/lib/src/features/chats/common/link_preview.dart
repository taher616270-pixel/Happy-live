import 'dart:convert';

import 'package:flutter/foundation.dart';

/// The card of the link in a message: what the SERVER read from the page (title, a line of description, the picture it stored,
/// the domain). The app never builds one from what a page says: it only shows what the server answered, in the composer
/// (before the send) and in the bubble (the same data the other side gets).
@immutable
class LinkPreview {
  const LinkPreview({
    required this.url,
    required this.title,
    this.description = '',
    this.image,
    this.domain = '',
  });

  /// The address the card opens: the first link of the message text.
  final String url;
  final String title;
  final String description;

  /// The relative path of the picture the server stored; null when the page had none.
  final String? image;
  final String domain;

  /// The card from the server's `link_preview` (a map), or null when it is missing or not a card: no web address or no title.
  static LinkPreview? fromWire(dynamic raw) {
    if (raw is String && raw.isNotEmpty) {
      try {
        raw = jsonDecode(raw);
      } catch (_) {
        return null;
      }
    }
    if (raw is! Map) return null;
    final url = '${raw['url'] ?? ''}'.trim();
    final title = '${raw['title'] ?? ''}'.trim();
    if (title.isEmpty || !_isWebAddress(url)) return null;
    final image = '${raw['image'] ?? ''}'.trim();
    return LinkPreview(
      url: url,
      title: title,
      description: '${raw['description'] ?? ''}'.trim(),
      image: image.isEmpty ? null : image,
      domain: '${raw['domain'] ?? ''}'.trim(),
    );
  }

  /// What is kept on the message row (the column `link_preview_json`); null for no card.
  static String? encode(dynamic raw) {
    final card = raw is LinkPreview ? raw : fromWire(raw);
    return card == null ? null : jsonEncode(card.toJson());
  }

  Map<String, dynamic> toJson() => {
        'url': url,
        'title': title,
        'description': description,
        'image': image,
        'domain': domain,
      };

  static bool _isWebAddress(String url) {
    final uri = Uri.tryParse(url);
    return uri != null && (uri.scheme == 'http' || uri.scheme == 'https') && uri.host.isNotEmpty;
  }

  @override
  bool operator ==(Object other) =>
      other is LinkPreview &&
      other.url == url &&
      other.title == title &&
      other.description == description &&
      other.image == image &&
      other.domain == domain;

  @override
  int get hashCode => Object.hash(url, title, description, image, domain);
}
