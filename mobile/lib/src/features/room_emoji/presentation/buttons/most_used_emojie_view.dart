import 'package:general/src/components/most_used/most_used_tracker.dart';
import 'package:general/src/features/room_emoji/room_emoji_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/room_emoji/data/model/most_used_snapshots.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';
import 'package:general/src/features/room_emoji/domain/entities/emoji_entity.dart';
import 'package:general/src/features/room_emoji/data/model/emoji_model.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_controller.dart';

final MostUsedTracker _emojiMostUsed = MostUsedTracker.ofKind('emoji');

/// First tab of the in-room emoji sheet: the user's own most-used emojis,
/// sorted by use count (device-local, per account — see [MostUsedTracker]).
class MostUsedEmojieView extends StatefulWidget {
  final String userId;

  const MostUsedEmojieView({required this.userId, super.key});

  /// Shared send path: local preview + realtime broadcast + usage recording.
  /// Called from both this tab and the category grids so the counter is
  /// bumped exactly once per actual send.
  static void sendEmojie(BuildContext context, EmojiEntity emoji,
      String userId) {
    Navigator.pop(context);

    EmojieController().showingEmojie(
      userId: userId,
      emojieData: EmojieData(
        emojie: emoji.emoji,
        emojieId: emoji.id,
        length: emoji.tLength,
        type: emoji.type,
      ),
      timeEmojie: emoji.tLength,
    );

    sendRoomData(
      data: {
        "messageContent": {
          "message": "showEmojie",
          "id": emoji.id,
          "emoji": emoji.emoji,
          "t_length": emoji.tLength,
          "id_user": userId,
          "type": emoji.type,
        }
      },
    );

    _emojiMostUsed.record(emoji.id, emoji.toMostUsedJson());
  }

  @override
  State<MostUsedEmojieView> createState() => _MostUsedEmojieViewState();
}

class _MostUsedEmojieViewState extends State<MostUsedEmojieView> {
  List<EmojiEntity> _emojis = const [];
  bool _loaded = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final items = await _emojiMostUsed.topItems();
    if (!mounted) return;
    setState(() {
      _emojis = items.map(EmojiModel.fromJson).toList();
      _loaded = true;
    });
  }

  @override
  Widget build(BuildContext context) {
    if (!_loaded) {
      return const Center(child: AppLoading(color: PinnedColors.gold));
    }

    if (_emojis.isEmpty) {
      return Center(
        child: AppEmptyState(
          accentColor: PinnedColors.gold,
          title: RoomEmojiStrings.mostUsed,
          message: RoomEmojiStrings.mostUsedEmojiEmptyMsg,
          titleStyle: context.bodyMedium.colorExt(ColorManager.white),
          messageStyle: context.bodySmall.colorExt(ColorManager.white),
        ),
      );
    }

    return GridView.builder(
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 5,
        crossAxisSpacing: 10.0,
        mainAxisSpacing: 10.0,
      ),
      padding: context.paddingAll(0),
      itemCount: _emojis.length,
      itemBuilder: (context, index) {
        final emoji = _emojis[index];
        return InkWell(
          onTap: () =>
              MostUsedEmojieView.sendEmojie(context, emoji, widget.userId),
          child: Padding(
            padding: context.paddingAll(10),
            child: emoji.type == "svga"
                ? CacheSvgaWidget(
                    url: EndPoints.getImage(emoji.emoji),
                    pauseWhenHidden: true,
                  )
                : emoji.type == "vap"
                    ? CachedVapWidget(url: emoji.emoji)
                    : emoji.type == "alpha"
                        ? CacheAlphaWidget(url: emoji.emoji)
                        : emoji.type == "mp4"
                            ? CacheVideoWidget(videoUrl: emoji.emoji)
                            : ImageViewWidget(
                                url: emoji.emoji,
                                boxFit: BoxFit.contain,
                              ),
          ),
        );
      },
    );
  }
}