import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/presentation/gift_frames.dart';
import 'package:general/src/features/gift/presentation/gift_overlays.dart';
import 'package:general/src/features/gift/presentation/gift_session.dart';
import 'package:general/src/features/gift/presentation/messages/gift_chat_line.dart';
import 'package:general/src/features/gift/presentation/messages/gift_chat_line_view.dart';
import 'package:general/src/features/gift/presentation/view/component/normal_gift/gift_button.dart';

/// The place `gift.session`: what a screen that hosts a live gift session draws and calls. The gifts fill
/// it with plain closures and widgets under these keys, the host reads them and knows no gift class.
///
///   overlay      Widget Function()                          the gift animation layers over the host's screen
///   total        Widget Function()                          the running gift total, as text
///   totalStat    ValueListenable<String?>                   the same total as a raw number for a rank widget
///   button       Widget Function(Map<String, Object?> v)    the gift button; [v] are the values of a [PlaceGiftTransport]
///   chatLine     Widget? Function(String text, double fontSize)   a gift announcement among the chat lines, or null for any other text
///   frames       Map<String, void Function(Map<String, dynamic> data)>   the wire types the gifts handle, with their handlers
///   start        void Function(Object? price)               the session starts; the running total begins at [price]
///   leave        void Function()                            the session is left (the synchronous part)
///   closeScreen  void Function()                            the host's screen goes away but the session may go on
///   minimize     void Function()                            the host is minimized and stays alive
///   tearDown     void Function()                            the deferred cleanup
final GiftTotalStat giftTotalStat = GiftTotalStat();

/// Top-level so a container rebuild registers the very same object again.
final PlaceEntry giftSessionEntry = PlaceEntry(
  id: 'gift',
  feature: 'gift',
  data: {
    'overlay': () => const GiftDisplayStack(),
    'total': () => const GiftTotalText(),
    'totalStat': giftTotalStat,
    'button': (Map<String, Object?> values) => GiftButton(
          transport: PlaceGiftTransport(values),
          myDataModel: MyDataModel.getInstance(),
        ),
    'chatLine': (String text, double fontSize) =>
        GiftChatLine.mentionsGift(text) ? GiftChatLineView(text: text, fontSize: fontSize) : null,
    'frames': giftFrames.handlers,
    'start': startGiftSession,
    'leave': leaveGiftSession,
    'closeScreen': closeGiftSessionScreen,
    'minimize': minimizeGiftSession,
    'tearDown': tearDownGiftSession,
  },
);
