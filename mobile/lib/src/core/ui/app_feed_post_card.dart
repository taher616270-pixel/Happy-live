import 'package:general/src/core/index.dart';

/// A post in a social feed (a moment): who posted on top (picture, name, the time, an optional action pill and a menu), the words, the
/// picture at its own shape with a double tap that likes, then the like / comment / share buttons with a view count at the end, the first
/// comment and "view all comments". [AppPostCard] is the channel layout (media first, folded text); this is the feed layout.
///
/// Nothing loads or sends here: every label is given already translated and every number already formatted ("2.4K"). The like button is
/// the `danger` role (a red heart that reads on the card in both looks); the heart that pops on a double tap is white.
class AppFeedPostCard extends StatelessWidget {
  const AppFeedPostCard({
    super.key,
    required this.publisherName,
    this.publisherAvatar,
    this.onPublisherTap,
    this.time,
    this.headerAction,
    this.trailing,
    this.body,
    this.bodyMaxLines = 3,
    this.highlight,
    this.media,
    this.mediaAspectRatio = 1,
    this.onDoubleTapLike,
    this.liked = false,
    this.likeLabel,
    this.onLike,
    this.commentLabel,
    this.onComment,
    this.onShare,
    this.viewsLabel,
    this.endAction,
    this.firstCommentName,
    this.firstCommentText,
    this.allCommentsLabel,
    this.onAllComments,
    this.onTap,
  });

  final String publisherName;

  /// At its own size (40).
  final Widget? publisherAvatar;
  final VoidCallback? onPublisherTap;

  /// Under the name ("5 min ago").
  final String? time;

  /// [AppPillAction], before the menu; null when there is nothing to do (the viewer already follows or owns the post).
  final Widget? headerAction;

  /// The menu button at the end of the header.
  final Widget? trailing;

  final String? body;
  final int bodyMaxLines;

  /// Words to mark in the body and in the first comment (search results).
  final String? highlight;

  /// The picture or the video tile, filling [mediaAspectRatio] (width / height) with rounded corners.
  final Widget? media;
  final double mediaAspectRatio;

  /// A double tap on the media: the white heart pops and this runs (the caller likes, and does not un-like).
  final VoidCallback? onDoubleTapLike;

  final bool liked;

  /// The like count, formatted; null draws the heart alone.
  final String? likeLabel;
  final VoidCallback? onLike;
  final String? commentLabel;
  final VoidCallback? onComment;
  final VoidCallback? onShare;

  /// With the eye icon at the end of the row; null draws none.
  final String? viewsLabel;

  /// At the end of the action row, drawn before the views when both are given (a button the post's feature draws: the moment's gift button).
  final Widget? endAction;

  /// The first comment line: the name in bold, then its words (one line, cut with an ellipsis).
  final String? firstCommentName;
  final String? firstCommentText;

  /// "View all comments (14)"; null draws none.
  final String? allCommentsLabel;
  final VoidCallback? onAllComments;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.lg.r + 2.r);
    final Color soft = AppRole.textSecondary;
    final double side = AppSpace.md.w + 2.w;
    final bool hasActions = likeLabel != null || onLike != null || commentLabel != null || onComment != null || onShare != null || viewsLabel != null || endAction != null;
    return Container(
      key: const ValueKey('feed_post_card'),
      decoration: BoxDecoration(color: AppRole.surface, borderRadius: radius, border: Border.all(color: AppRole.border)),
      padding: EdgeInsets.only(bottom: AppSpace.sm.h + 2.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          Padding(
            padding: EdgeInsetsDirectional.only(start: AppSpace.md.w, end: AppSpace.xs.w, top: AppSpace.xs.h, bottom: 0),
            child: Row(
              children: [
                Expanded(
                  child: GestureDetector(
                    key: const ValueKey('feed_post_publisher'),
                    behavior: HitTestBehavior.opaque,
                    onTap: onPublisherTap,
                    child: Padding(
                      padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
                      child: Row(
                        children: [
                          if (publisherAvatar != null) ...[publisherAvatar!, SizedBox(width: AppSpace.sm.w + 2.w)],
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(publisherName, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.body(context).w700),
                                if (time != null) Text(time!, key: const ValueKey('feed_post_time'), maxLines: 1, style: AppText.caption(context, color: soft)),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                if (headerAction != null) ...[AppSpace.xs.wBox, headerAction!],
                if (trailing != null) trailing!,
              ],
            ),
          ),
          if (body != null && body!.isNotEmpty)
            Padding(
              padding: EdgeInsetsDirectional.only(start: side, end: side, bottom: AppSpace.sm.h + 2.h),
              child: AppHighlightedText(
                body!,
                query: highlight,
                maxLines: bodyMaxLines,
                style: AppText.body(context).copyWith(height: 1.5),
              ),
            ),
          if (media != null)
            Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
              child: ClipRRect(
                key: const ValueKey('feed_post_media'),
                borderRadius: BorderRadius.circular(AppRadius.lg.r),
                child: AppHeartBurst(
                  onDoubleTap: onDoubleTapLike,
                  child: AspectRatio(
                    aspectRatio: mediaAspectRatio,
                    child: ColoredBox(color: AppRole.surfaceSunken, child: media),
                  ),
                ),
              ),
            ),
          if (hasActions)
            Padding(
              padding: EdgeInsetsDirectional.only(start: AppSpace.sm.w, end: side, top: AppSpace.xs.h),
              child: Row(
                children: [
                  _Action(
                    keyName: 'feed_post_like',
                    icon: liked ? AppSvg.heartFilled : AppSvg.heart,
                    color: liked ? AppRole.danger : AppRole.textPrimary,
                    label: likeLabel,
                    onTap: onLike,
                  ),
                  _Action(keyName: 'feed_post_comment', icon: AppSvg.comment, color: AppRole.textPrimary, label: commentLabel, onTap: onComment),
                  if (onShare != null) _Action(keyName: 'feed_post_share', icon: AppSvg.share, color: AppRole.textPrimary, onTap: onShare),
                  const Spacer(),
                  if (endAction != null) endAction!,
                  if (viewsLabel != null) ...[
                    AppSvgIcon(AppSvg.eye, size: AppSize.iconSm + 2, color: soft),
                    AppSpace.xs.wBox,
                    Text(viewsLabel!, key: const ValueKey('feed_post_views'), style: AppText.caption(context, color: soft)),
                  ],
                ],
              ),
            ),
          if (firstCommentText != null && firstCommentText!.isNotEmpty)
            Padding(
              padding: EdgeInsetsDirectional.only(start: side, end: side, top: AppSpace.xs.h),
              child: Text.rich(
                TextSpan(children: [
                  if (firstCommentName != null) TextSpan(text: '$firstCommentName ', style: AppText.preview(context, color: AppRole.textPrimary).w700),
                  ...AppHighlightedText.spansOf(firstCommentText!, highlight, AppText.preview(context, color: AppRole.textPrimary)),
                ]),
                key: const ValueKey('feed_post_first_comment'),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ),
          if (allCommentsLabel != null)
            GestureDetector(
              key: const ValueKey('feed_post_all_comments'),
              behavior: HitTestBehavior.opaque,
              onTap: onAllComments,
              child: Padding(
                padding: EdgeInsetsDirectional.only(start: side, end: side, top: AppSpace.xs.h),
                child: Text(allCommentsLabel!, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.caption(context, color: soft)),
              ),
            ),
        ],
      ),
    );
  }
}

class _Action extends StatelessWidget {
  const _Action({required this.keyName, required this.icon, required this.color, this.label, this.onTap});

  final String keyName;
  final AppSvg icon;
  final Color color;
  final String? label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      key: ValueKey(keyName),
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: AppSize.rowMin.h - 4.h),
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              AppSvgIcon(icon, color: color),
              if (label != null) ...[AppSpace.xs.wBox, Text(label!, style: AppText.preview(context, color: AppRole.textPrimary))],
            ],
          ),
        ),
      ),
    );
  }
}
