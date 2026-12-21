import 'package:flutter/material.dart';
import 'package:flutter_svga/flutter_svga.dart';

import 'contrib_assets.dart';
import 'contrib_models.dart';
import 'contrib_widgets.dart';

/// The top three of the room rank board — `top_three_widget.dart`
/// and `item_rank_top_three.dart` of TGParty: the first place raised
/// in the middle under the big crown frame, second and third lower
/// at the sides, each with face, name and amount. A place nobody
/// holds yet keeps its frame and an empty face; no name or figure
/// is invented for it.
class ContribPodium extends StatelessWidget {
  const ContribPodium({super.key, required this.top});

  /// Best first; may hold fewer than three entries.
  final List<ContribEntry> top;

  @override
  Widget build(BuildContext context) {
    ContribEntry? at(int rank) => top.length >= rank ? top[rank - 1] : null;
    return SizedBox(
      height: 275,
      child: Stack(
        alignment: AlignmentDirectional.bottomCenter,
        clipBehavior: Clip.none,
        children: [
          Positioned(
            top: 4,
            child: _TopPlace(entry: at(1), rank: 1, isUpper: true),
          ),
          Positioned(
            left: -15,
            bottom: 10,
            child: _TopPlace(entry: at(2), rank: 2, isUpper: false),
          ),
          Positioned(
            right: -15,
            bottom: 10,
            child: _TopPlace(entry: at(3), rank: 3, isUpper: false),
          ),
        ],
      ),
    );
  }
}

class _TopPlace extends StatelessWidget {
  const _TopPlace({
    required this.entry,
    required this.rank,
    required this.isUpper,
  });

  final ContribEntry? entry;
  final int rank;
  final bool isUpper;

  @override
  Widget build(BuildContext context) {
    final faceSize = isUpper ? 65.0 : 60.0;
    final frameWidth = isUpper ? 320.0 : 130.0;
    final frameHeight = isUpper ? 160.0 : 100.0;
    return SizedBox(
      width: isUpper ? 270 : 170,
      child: Stack(
        alignment: Alignment.topCenter,
        clipBehavior: Clip.none,
        children: [
          // Face under the crown frame, centred on each other.
          SizedBox(
            width: frameWidth,
            height: frameHeight,
            child: Stack(
              alignment: Alignment.center,
              clipBehavior: Clip.none,
              children: [
                ContribAvatar(entry: entry, size: faceSize),
                IgnorePointer(
                  child: SVGAEasyPlayer(
                    key: ValueKey('contrib-rank-frame-$rank'),
                    assetsName: ContribAssets.rankFrames[rank - 1],
                    fit: BoxFit.fill,
                    loops: true,
                    volume: 0,
                    muted: true,
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: EdgeInsets.only(top: isUpper ? 130 : 105),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox(
                  width: 130,
                  child: Text(
                    entry?.name.trim() ?? '',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 14,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ),
                if (entry != null && entry!.hasIdentity) ...[
                  const SizedBox(height: 2),
                  ContribIdentityRow(entry: entry!, centered: true),
                ],
                if (entry != null)
                  ContribAmount(
                    amount: entry!.amount,
                    color: Colors.white,
                    fontSize: 14,
                    coinSize: 20,
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
