import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/features/moment/domain/moment_ownership.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/presentation/moment_relative_time.dart';
import 'package:general/src/features/moment/presentation/moment_text_direction.dart';
import 'package:general/src/features/moment/presentation/view/component/moment_content/moment_content_screen.dart';
import 'package:general/src/features/moment/presentation/view/component/moment_details/moment_details_screen.dart';
import 'package:general/src/features/moment/presentation/view/component/report_moment/report_moment_dialog.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_images_pager.dart';
import 'package:general/src/features/moment/presentation/moment_share.dart';
import 'package:general/src/features/moment/presentation/moment_gift_sent.dart';
import 'package:general/src/features/moment/presentation/moment_gift_transport.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_gift_button.dart';
import 'package:visibility_detector/visibility_detector.dart';

/// One moment of the feed (or of the search results) as a card: the kit's post card filled with the moment. A view is sent once the card
/// has been on screen for half a second.
class MomentFeedCard extends StatefulWidget {
  const MomentFeedCard({
    super.key,
    required this.moment,
    required this.index,
    required this.type,
    required this.bloc,
    this.highlight,
  });

  final MomentEntity moment;

  /// The place of the moment in the list of [type] the bloc holds (the detail screens read it from there).
  final int index;
  final MomentType type;
  final MomentBloc bloc;
  final String? highlight;

  /// How long a card stays visible before it counts as seen.
  static const Duration seenAfter = Duration(milliseconds: 500);

  /// Forgets the moments already counted (a test starts from none).
  @visibleForTesting
  static void forgetSeen() => _MomentFeedCardState._counted.clear();

  @override
  State<MomentFeedCard> createState() => _MomentFeedCardState();
}

class _MomentFeedCardState extends State<MomentFeedCard> {
  /// The moments already counted in this run of the app: the server counts one view for each user, so a second call is only noise.
  static final Set<int> _counted = {};

  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _visibility(VisibilityInfo info) {
    final id = widget.moment.momentId;
    if (_counted.contains(id)) return;
    if (info.visibleFraction >= 0.5) {
      _timer ??= Timer(MomentFeedCard.seenAfter, () {
        _counted.add(id);
        widget.bloc.feedSource.recordView(id);
      });
    } else {
      _timer?.cancel();
      _timer = null;
    }
  }

  void _openContent() {
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => MomentContentScreen(
          momentBloc: widget.bloc,
          type: widget.type,
          currentMoment: widget.moment,
          currentMomentIndex: widget.index,
          momentId: widget.moment.momentId,
        ),
      ),
    );
  }

  void _openGifts() => openGiftsOfMoment(context, widget.bloc, () => widget.moment);

  void _like({required bool toggle}) {
    final m = widget.moment;
    if (!toggle && m.isLike) return;
    widget.bloc.add(LikeMomentData(momentId: m.momentId.toString()));
    widget.bloc.add(UpdateIsLikeEvent(
      momentId: m.momentId,
      type: widget.type,
      isLike: !m.isLike,
      likeNum: m.isLike ? m.likeNum - 1 : m.likeNum + 1,
    ));
  }

  Future<void> _share() async {
    try {
      final payload = <String, dynamic>{
        'type': 'moment',
        'id': widget.moment.momentId.toString(),
        'data': MomentModel.fromEntity(widget.moment),
        'path': 'moment',
      };
      final String link = await DynamicLinkHandler.instance.buildShareLink(DynamicLinkHandler.encodePayload(payload));
      await shareMoment(source: widget.bloc.feedSource, momentId: widget.moment.momentId, link: Uri.parse(link), subject: MomentStrings.amazingMoment.tr());
    } catch (_) {
      if (mounted) AppToast.error(context, MomentStrings.unableToShareMoment.tr());
    }
  }

  Widget _menu(MomentEntity m) {
    final bool mine = isMyMoment(m, MyDataModel.getInstance().id);
    return PopupMenuButton<int>(
      key: const ValueKey('moment_card_menu'),
      icon: AppSvgIcon(AppSvg.more, size: AppSize.icon + 4, color: AppRole.textPrimary),
      color: AppRole.surface,
      onSelected: (value) {
        if (value == 1) {
          Navigator.push(context, MaterialPageRoute(builder: (_) => MomentReportDialog(momentId: m.momentId.toString())));
        } else if (value == 2) {
          widget.bloc.add(DeleteMomentData(type: widget.type, momentId: m.momentId.toString(), context: context));
        }
      },
      itemBuilder: (_) => [
        PopupMenuItem(value: mine ? 2 : 1, child: Text((mine ? StringManager.delete : MomentStrings.flag).tr(), style: AppText.body(context))),
      ],
    );
  }

  void _openImage(MomentEntity m, int index) => Navigator.push(
        context,
        MomentViewerRoute(
          builder: (_) => MomentDetailstScreen(
            onComment: _openContent,
            onShare: _share,
            currentMoment: m,
            currentMomentIndex: widget.index,
            momentId: m.momentId,
            type: widget.type,
            momentBloc: widget.bloc,
            imageIndex: index,
          ),
        ),
      );

  Widget? _media(MomentEntity m) {
    if (m.images.isEmpty) return null;
    if (m.images.length == 1) {
      final only = m.images.first;
      return GestureDetector(
        onTap: () => _openImage(m, 0),
        child: ImageViewWidget(key: ValueKey(only.image), url: only.image, isLocal: only.isLocal, boxFit: BoxFit.cover),
      );
    }
    return MomentImagesPager(images: m.images, onOpen: (i) => _openImage(m, i));
  }

  @override
  Widget build(BuildContext context) {
    final m = widget.moment;
    final bool mine = isMyMoment(m, MyDataModel.getInstance().id);
    final bool followed = m.isFollow || m.isFollowingAuthor;
    final double ratio = m.imageWidth > 0 && m.imageHeight > 0 ? (m.imageWidth / m.imageHeight).clamp(0.75, 1.6) : 1;
    final String locale = context.locale.languageCode;
    return VisibilityDetector(
      key: ValueKey('moment_card_visibility_${m.momentId}'),
      onVisibilityChanged: _visibility,
      child: AppFeedPostCard(
        publisherName: m.userName,
        publisherAvatar: UserImage(image: m.userImage, displayName: m.userName, imageSize: AppSize.avatarSm.w),
        onPublisherTap: () => Methods().userProfileNavigator(context: context, userId: '${m.userId}'),
        time: momentRelativeTime(m.creeatedTime, locale: locale),
        headerAction: mine || followed
            ? null
            : MomentFollowPill(
                label: MomentStrings.follow.tr(),
                onTap: () => widget.bloc.add(MomentFollowEvent(momentId: m.momentId, userID: m.userId, currentMoment: m)),
              ),
        trailing: _menu(m),
        body: isolateByFirstStrong(m.moment),
        highlight: widget.highlight,
        media: _media(m),
        mediaAspectRatio: ratio,
        onDoubleTapLike: () => _like(toggle: false),
        liked: m.isLike,
        likeLabel: AppNum.adaptive(m.likeNum, tight: true),
        onLike: () => _like(toggle: true),
        commentLabel: AppNum.adaptive(m.commentNum, tight: true),
        onComment: _openContent,
        onShare: _share,
        endAction: momentHasGifts ? MomentGiftButton(count: m.giftsCount, onTap: mine ? null : _openGifts) : null,
        firstCommentName: m.firstCommentName.isEmpty ? null : m.firstCommentName,
        firstCommentText: m.firstCommentText,
        allCommentsLabel: m.commentNum > 0 ? MomentStrings.viewAllComments.tr(namedArgs: {'count': AppNum.adaptive(m.commentNum, tight: true)}) : null,
        onAllComments: _openContent,
        onTap: _openContent,
      ),
    );
  }
}
