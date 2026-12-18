import 'package:general/src/core/index.dart';

/// Fixed in dp (not scaled by the screen): the card is the same size on every phone, like the bubble it sits in.
const double _cardWidth = 240;

/// A shared video or picture inside a message: the thumbnail with a round play button, the title and who made it (a small
/// picture and the name). It plays and opens nothing itself: [onTap] is the caller's, and the thumbnail and the owner's picture
/// are built by the caller. Drawn inside an `AppMessageShell(bare: true)`, like the other cards of the chat.
class AppMediaShareCard extends StatelessWidget {
  const AppMediaShareCard({
    super.key,
    required this.title,
    this.thumbnail,
    this.ownerName = '',
    this.ownerAvatar,
    this.showPlay = true,
    this.onTap,
    this.semanticLabel,
  });

  final String title;

  /// The picture, built by the caller; it fills the top of the card at 4:5 and is cropped, never stretched.
  final Widget? thumbnail;
  final String ownerName;

  /// The owner's round picture, built by the caller.
  final Widget? ownerAvatar;
  final bool showPlay;
  final VoidCallback? onTap;

  /// What a screen reader says for the card (the caller's translated "open").
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    final String name = ownerName.trim();
    return Semantics(
      button: onTap != null,
      label: semanticLabel,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(AppRadius.sm),
        child: Material(
          color: AppRole.surfaceSunken,
          child: InkWell(
            key: const ValueKey('media_share_card'),
            onTap: onTap,
            child: SizedBox(
              width: _cardWidth,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  AspectRatio(
                    key: const ValueKey('media_share_card_thumb'),
                    aspectRatio: 4 / 5,
                    child: Stack(
                      fit: StackFit.expand,
                      children: [
                        thumbnail ??
                            ColoredBox(
                              color: AppRole.surfaceSunken,
                              child: const Center(child: AppIcon(Icons.videocam_rounded, tone: AppIconTone.secondary)),
                            ),
                        if (showPlay)
                          Center(
                            child: Container(
                              key: const ValueKey('media_share_card_play'),
                              width: AppSize.avatarSm.h,
                              height: AppSize.avatarSm.h,
                              decoration: BoxDecoration(color: AppRole.coverGlass, shape: BoxShape.circle),
                              child: Icon(Icons.play_arrow_rounded, size: AppSize.icon.h, color: AppRole.onDark),
                            ),
                          ),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.sm),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        if (title.trim().isNotEmpty)
                          Text(
                            title.trim(),
                            key: const ValueKey('media_share_card_title'),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: AppText.body(context, color: AppRole.textPrimary).w600,
                          ),
                        if (name.isNotEmpty || ownerAvatar != null)
                          Padding(
                            padding: const EdgeInsets.only(top: AppSpace.xs),
                            child: Row(
                              key: const ValueKey('media_share_card_owner'),
                              children: [
                                if (ownerAvatar != null)
                                  SizedBox(width: AppSize.avatarSm.h * 0.5, height: AppSize.avatarSm.h * 0.5, child: ClipOval(child: ownerAvatar)),
                                if (ownerAvatar != null && name.isNotEmpty) const SizedBox(width: AppSpace.xs),
                                if (name.isNotEmpty)
                                  Expanded(
                                    child: Text(
                                      name,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: AppText.caption(context, color: AppRole.textSecondary),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
