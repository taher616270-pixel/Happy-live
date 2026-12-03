import 'dart:convert';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// A gift sent inside a one-to-one conversation, drawn as a message. The server writes the card (`type: gift`, in the payment's own
/// transaction) and the chat hands it over through the `chat.message_renderers` place with `body` (the JSON payload), `isMine` and
/// `replyPreview`; the chat imports nothing of this.
class GiftCardMessage extends StatelessWidget {
  const GiftCardMessage({super.key, required this.view});

  final Map<String, Object?> view;

  /// The wire word of the card and the integer every installed database stores for it (a number only this feature uses: never change it).
  static const String wire = 'gift';
  static const int dbId = 21;

  /// What the card says: the gift's name, picture and how many were sent. Tolerates a payload it cannot read.
  static GiftCardData parse(String raw) {
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map) {
        return GiftCardData(
          name: '${decoded['name'] ?? ''}',
          image: '${decoded['img'] ?? ''}',
          count: int.tryParse('${decoded['num'] ?? 1}') ?? 1,
        );
      }
    } catch (_) {}
    return const GiftCardData(name: '', image: '', count: 1);
  }

  @override
  Widget build(BuildContext context) {
    final bool isMe = view['isMine'] == true;
    final data = parse('${view['body'] ?? ''}');
    return Padding(
      padding: context.paddingAll(AppSpace.xs),
      child: Row(
        mainAxisAlignment: isMe ? MainAxisAlignment.end : MainAxisAlignment.start,
        children: [
          Container(
            key: const ValueKey('gift_card_message'),
            padding: context.paddingAll(AppSpace.xs),
            decoration: BoxDecoration(
              borderRadius: AppRadius.sm.radius,
              color: isMe ? ColorManager.primary : ColorManager.surfaceCardColor,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (view['replyPreview'] is Widget) view['replyPreview']! as Widget,
                if (data.image.isNotEmpty) ImageViewWidget(boxFit: BoxFit.contain, url: data.image, height: 80.h, width: 80.w),
                Text(data.label),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class GiftCardData {
  const GiftCardData({required this.name, required this.image, required this.count});

  final String name;
  final String image;
  final int count;

  /// The gift's name (the server's data, already in the user's language) and how many were sent.
  String get label => '$name  x$count'.trim();
}

/// The chat draws a message of type `gift` with this; top-level so a container rebuild registers the very same object again.
final PlaceEntry giftCardRenderer = PlaceEntry(
  id: GiftCardMessage.wire,
  feature: 'gift',
  data: {
    'builder': (BuildContext context, Map<String, Object?> message) => GiftCardMessage(view: message),
    'contentType': <String, Object?>{
      'dbId': GiftCardMessage.dbId,
      'sendWire': GiftCardMessage.wire,
      'listWire': GiftCardMessage.wire,
      'inboundWires': <String>[GiftCardMessage.wire],
      'previewGlyph': '🎁',
      'bodyIsPayload': true,
    },
  },
);
