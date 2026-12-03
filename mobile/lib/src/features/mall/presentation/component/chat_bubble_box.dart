import 'package:flutter/widgets.dart';
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/features/mall/presentation/component/nine_patch_bubble.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';

/// The one chat bubble: art from [url], sized by its text.
///
/// The server used to send the text inset per bubble and every call site
/// stacked its own `Padding`/`Column` on it, so one place forgot the
/// `mainAxisSize.min` (the store preview filled the screen height, app#169) and
/// another put text on the ornaments (app#167). Now the margin is one constant
/// plus the art's own measured body insets on all four sides, the column is
/// always as tall as its text, and the width is capped.
class ChatBubbleBox extends StatelessWidget {
  const ChatBubbleBox({
    super.key,
    required String this.url,
    required this.child,
    this.maxWidth,
  }) : filePath = null;

  /// The same layout over a local art file, for tests.
  @visibleForTesting
  const ChatBubbleBox.fromFile({
    super.key,
    required String this.filePath,
    required this.child,
    this.maxWidth,
  }) : url = null;

  /// Space between the text and the solid body of the bubble.
  static const EdgeInsetsDirectional textMargin =
      EdgeInsetsDirectional.all(AppSpace.sm);

  /// Share of the screen width a bubble may take when the parent has no limit.
  static const double maxWidthShare = 0.85;

  final String? url;
  final String? filePath;
  final Widget child;
  final double? maxWidth;

  @override
  Widget build(BuildContext context) {
    final cap =
        maxWidth ?? MediaQuery.sizeOf(context).width * maxWidthShare;
    final content = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [child],
    );
    final path = filePath;
    return ConstrainedBox(
      constraints: BoxConstraints(maxWidth: cap),
      child: path != null
          ? NinePatchBubbleFrame(
              filePath: path,
              padding: textMargin,
              fallback: (_) => Container(
                padding: textMargin,
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadius.sm),
                  color: AppRole.textSecondary.withValues(alpha: 0.25),
                ),
                child: content,
              ),
              child: content,
            )
          : ImageViewWidget(
              url: url!,
              boxFit: BoxFit.fill,
              wrapsChild: true,
              skipLoadingPlaceholder: true,
              padding: textMargin,
              // Nine-sliced around the text (a bubble is as tall as its text,
              // and its art is not): see nine_patch_bubble.dart. Animated art
              // is sliced too, measured on its first frame. No width: honouring
              // the width the chat passes made a short message's bubble as wide
              // as the row (app#144).
              fileBuilder: (file, plain) => NinePatchBubbleFrame(
                filePath: file,
                padding: textMargin,
                fallback: (_) => plain(),
                child: content,
              ),
              child: content,
            ),
    );
  }
}
