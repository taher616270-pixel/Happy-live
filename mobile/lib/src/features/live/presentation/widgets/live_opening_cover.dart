import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/live_opening.dart';

/// The broadcast screen before the connection is up: the card's cover, the broadcast's name and its host, with a way back. It is
/// drawn from the first frame, from what the card already carries, and goes away when the stream is connected.
class LiveOpeningCover extends StatelessWidget {
  const LiveOpeningCover({super.key, required this.card, required this.onBack});

  final LiveOpeningCard card;
  final VoidCallback onBack;

  @override
  Widget build(BuildContext context) {
    final title = (card.title ?? '').trim();
    final owner = (card.ownerName ?? '').trim();
    return Stack(
      fit: StackFit.expand,
      children: [
        ColoredBox(color: AppRole.shadow(1)),
        if ((card.cover ?? '').isNotEmpty)
          ImageViewWidget(url: EndPoints.getImage(card.cover!), boxFit: BoxFit.cover),
        ColoredBox(color: AppRole.shadow(0.45)),
        PositionedDirectional(
          top: MediaQuery.paddingOf(context).top + AppSpace.sm,
          start: AppSpace.sm,
          child: AppIconButton(
            onPressed: onBack,
            icon: Icons.arrow_back,
            onCover: true,
            semanticLabel: LiveStrings.exit.tr(),
          ),
        ),
        Center(
          child: Padding(
            padding: const EdgeInsets.all(AppSpace.lg),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if ((card.ownerImage ?? '').isNotEmpty)
                  ImageViewWidget(
                    url: EndPoints.getImage(card.ownerImage!),
                    width: 72,
                    height: 72,
                    shape: BoxShape.circle,
                    displayName: owner,
                  ),
                if (title.isNotEmpty) ...[
                  const SizedBox(height: AppSpace.md),
                  Text(
                    title,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: AppText.title(context, color: AppRole.onDark),
                  ),
                ],
                if (owner.isNotEmpty) ...[
                  const SizedBox(height: AppSpace.xs),
                  Text(
                    owner,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.caption(context, color: AppRole.onDark),
                  ),
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }
}
