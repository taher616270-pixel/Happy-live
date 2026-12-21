/// The TGParty room-rank art, as bundled for the web.
///
/// The top-three crowns/frames are the animated SVGA frames of
/// `top_three_widget.dart` (`hel_room_rank_1/2/3` in the mobile
/// pack, bundled here under `assets/tgparty/rooms/`), and the coin
/// is the pack's `tiger_coin_icon.png` (`RoomAssets.coinIcon`).
class ContribAssets {
  /// Crown frame per place: first, second, third.
  static const List<String> rankFrames = [
    'assets/tgparty/rooms/top1room.svga',
    'assets/tgparty/rooms/top2room.svga',
    'assets/tgparty/rooms/top3room.svga',
  ];

  static const String coin = 'assets/gifts/tiger_coin_icon.png';
}
