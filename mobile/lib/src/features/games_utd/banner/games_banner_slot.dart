import 'package:general/src/core/base/place_actions.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/games_utd/banner/normal_games_banner.dart';

/// A game win announced to everyone, drawn in the shell's banner layer from the shared banner queue. It draws nothing
/// while the current banner of the queue is not a game one.
final StripRenderer gamesWinBannerSlot = StripRenderer(
  id: 'game',
  order: 20,
  feature: 'games_utd',
  builder: (_, __, ___) => const _GameBanner(),
);

class _GameBanner extends StatelessWidget {
  const _GameBanner();

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<Map<String, dynamic>?>(
      valueListenable: PlaceActions.watch<Map<String, dynamic>?>('strip.queue', null),
      builder: (_, data, __) {
        if (data == null || data.isEmpty || data['bannerType'] != 'game') {
          return const SizedBox();
        }
        return Positioned(
          top: 20.h,
          left: 0.w,
          right: 0.w,
          child: NormalGamesBanner(
            key: ValueKey('game_${data['_seq'] ?? data['_ts']}'),
            username: data["uName"] ?? "",
            coins: data["coins"] ?? "",
            userImage: data["uImage"] ?? "",
            gameImage: data["gImage"] ?? "",
            speed: data["speed"] ?? "normal",
          ),
        );
      },
    );
  }
}
