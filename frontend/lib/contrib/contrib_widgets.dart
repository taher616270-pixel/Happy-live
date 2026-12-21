import 'package:flutter/material.dart';

import 'contrib_assets.dart';
import 'contrib_models.dart';

/// The fixed colours of TGParty's room rank sheet, from the pack:
/// the sheet and the reader's bar are `plumTop`
/// (`RoomColors.followButtonGrident` / `userContainer`), the amount
/// ink is `amberAccent`, and the pinned gold is `PinnedColors.gold`.
abstract final class ContribColors {
  static const Color sheet = Color(0xFF2A1B4D);
  static const Color amount = Color(0xFFFFA431);
  static const Color gold = Color(0xFFF0D060);
}

/// A network picture that draws nothing when it is missing or fails —
/// the sheet never shows a broken-image placeholder for a badge or
/// frame the server did not really send.
class ContribNetImage extends StatelessWidget {
  const ContribNetImage({
    super.key,
    required this.url,
    this.width,
    this.height,
    this.fit = BoxFit.contain,
  });

  final String url;
  final double? width;
  final double? height;
  final BoxFit fit;

  @override
  Widget build(BuildContext context) {
    final value = url.trim();
    if (!value.startsWith('http://') && !value.startsWith('https://')) {
      return SizedBox(width: width, height: height);
    }
    return Image.network(
      value,
      width: width,
      height: height,
      fit: fit,
      errorBuilder: (_, __, ___) => SizedBox(width: width, height: height),
    );
  }
}

/// The face of a ranked user (`UserImage` in the pack): the picture
/// in a circle, the name's first letter under it when there is no
/// picture, and the worn frame picture over it when the server sent
/// one. The frame box is wider than the face, as on a seat.
class ContribAvatar extends StatelessWidget {
  const ContribAvatar({
    super.key,
    required this.entry,
    required this.size,
  });

  final ContribEntry? entry;
  final double size;

  @override
  Widget build(BuildContext context) {
    final name = entry?.name.trim() ?? '';
    final face = Container(
      width: size,
      height: size,
      decoration: const BoxDecoration(
        shape: BoxShape.circle,
        color: Color(0xFF3B2A63),
      ),
      alignment: Alignment.center,
      child: name.isEmpty
          ? Icon(Icons.person_rounded,
              color: Colors.white54, size: size * 0.55)
          : Text(
              name.characters.first,
              style: TextStyle(
                color: Colors.white,
                fontSize: size * 0.42,
                fontWeight: FontWeight.w700,
              ),
            ),
    );
    final avatarUrl = entry?.avatarUrl ?? '';
    final picture = avatarUrl.startsWith('http')
        ? ClipOval(
            child: Image.network(
              avatarUrl,
              width: size,
              height: size,
              fit: BoxFit.cover,
              errorBuilder: (_, __, ___) => face,
            ),
          )
        : face;
    final frameUrl = entry?.frameUrl ?? '';
    if (frameUrl.isEmpty) return picture;
    final frameSize = size * 1.45;
    return SizedBox(
      width: size,
      height: size,
      child: Stack(
        clipBehavior: Clip.none,
        alignment: Alignment.center,
        children: [
          picture,
          ContribNetImage(
            url: frameUrl,
            width: frameSize,
            height: frameSize,
            fit: BoxFit.contain,
          ),
        ],
      ),
    );
  }
}

/// The mini identity row under a name (`user_info_rank_widget.dart`):
/// the charm plate, then the wealth plate, each in its own shape and
/// never stretched. A level whose plate picture the server did not
/// send is written as its number instead of being dropped; a level
/// of 0 draws nothing.
class ContribIdentityRow extends StatelessWidget {
  const ContribIdentityRow({super.key, required this.entry, this.centered = false});

  final ContribEntry entry;
  final bool centered;

  @override
  Widget build(BuildContext context) {
    final plates = <Widget?>[
      _plate(entry.charmBadgeUrl, entry.charmLevel),
      _plate(entry.wealthBadgeUrl, entry.wealthLevel),
    ].whereType<Widget>().toList();
    if (plates.isEmpty) return const SizedBox.shrink();
    return Row(
      mainAxisSize: MainAxisSize.min,
      mainAxisAlignment:
          centered ? MainAxisAlignment.center : MainAxisAlignment.start,
      children: [
        for (var i = 0; i < plates.length; i++) ...[
          if (i > 0) const SizedBox(width: 4),
          plates[i],
        ],
      ],
    );
  }

  Widget? _plate(String badgeUrl, int level) {
    if (badgeUrl.isNotEmpty) {
      return ContribNetImage(url: badgeUrl, height: 16, fit: BoxFit.contain);
    }
    if (level <= 0) return null;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
      decoration: BoxDecoration(
        color: Colors.black.withValues(alpha: 0.25),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        'Lv.$level',
        style: const TextStyle(
          color: Colors.white,
          fontSize: 10,
          fontWeight: FontWeight.w700,
          height: 1.1,
        ),
      ),
    );
  }
}

/// The coin of the pack beside an amount (`wallet.coin_icon`).
class ContribCoin extends StatelessWidget {
  const ContribCoin({super.key, this.size = 15});

  final double size;

  @override
  Widget build(BuildContext context) {
    return Image.asset(
      ContribAssets.coin,
      width: size,
      height: size,
      fit: BoxFit.contain,
      errorBuilder: (_, __, ___) => SizedBox(width: size, height: size),
    );
  }
}

/// An amount with its coin, as the standing label draws it: the
/// figure first, the coin after it, in the amount ink.
class ContribAmount extends StatelessWidget {
  const ContribAmount({
    super.key,
    required this.amount,
    this.color = ContribColors.amount,
    this.fontSize = 14,
    this.coinSize = 15,
  });

  final int amount;
  final Color color;
  final double fontSize;
  final double coinSize;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      textDirection: TextDirection.ltr,
      children: [
        Text(
          contribFmt(amount),
          style: TextStyle(
            color: color,
            fontSize: fontSize,
            fontWeight: FontWeight.w700,
          ),
        ),
        const SizedBox(width: 4),
        ContribCoin(size: coinSize),
      ],
    );
  }
}

/// `AppNum.adaptive` of the pack: whole below a thousand, then the
/// short form (1.2K, 455.7K, 35M), floored so a figure is never
/// rounded up.
String contribFmt(int value) {
  final negative = value < 0;
  final n = value.abs();
  String out;
  if (n < 1000) {
    out = '$n';
  } else {
    const units = ['K', 'M', 'B', 'T', 'Q'];
    var scaled = n.toDouble();
    var unit = -1;
    while (scaled >= 1000 && unit < units.length - 1) {
      scaled /= 1000;
      unit++;
    }
    // One decimal, floored; a ".0" is dropped.
    final floored = (scaled * 10).floor() / 10;
    out = floored == floored.truncateToDouble()
        ? '${floored.toInt()}${units[unit]}'
        : '${floored.toStringAsFixed(1)}${units[unit]}';
  }
  return negative ? '-$out' : out;
}
