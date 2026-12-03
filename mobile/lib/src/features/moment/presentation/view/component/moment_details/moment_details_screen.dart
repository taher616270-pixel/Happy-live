import 'package:general/src/components/person_look/gender_widget.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/presentation/moment_gift_sent.dart';
import 'package:general/src/features/moment/presentation/moment_gift_transport.dart';
import 'package:general/src/features/moment/presentation/moment_text_direction.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_gift_button.dart';
import '../../../../../../core/index.dart';

/// The route of the full screen picture: it does not hide the page under it, so the feed shows through while the picture is dragged away and is
/// exactly where it was (same scroll) when the picture is gone.
class MomentViewerRoute<T> extends PageRouteBuilder<T> {
  MomentViewerRoute({required WidgetBuilder builder})
      : super(
          opaque: false,
          barrierColor: null,
          transitionDuration: const Duration(milliseconds: 200),
          reverseTransitionDuration: const Duration(milliseconds: 150),
          pageBuilder: (context, _, __) => builder(context),
          transitionsBuilder: (context, animation, _, child) => FadeTransition(opacity: animation, child: child),
        );
}

/// The picture(s) of a moment over the whole screen. A drag up or down moves the picture with the finger while the black behind it fades; past
/// [dismissDistance] (or a quick flick) it leaves and the page under it is back where it was, before that it settles back. Sideways swipes
/// still go between the pictures, a zoomed picture is panned (never dismissed), and the text sits on a dark gradient so it reads on any picture.
class MomentDetailstScreen extends StatefulWidget {
  final int momentId;
  final int currentMomentIndex;
  final int? imageIndex;
  final MomentEntity currentMoment;
  final MomentType type;
  final MomentBloc momentBloc;

  /// The comment and share buttons of the bar (the screen that opens the picture says what they do; none given, none drawn).
  final VoidCallback? onComment;
  final VoidCallback? onShare;

  /// The black behind the picture (a screenshot tool lays a light picture there to show the scrims).
  @visibleForTesting
  final Color? backdrop;

  /// How far (kit units) a drag must go to close the picture.
  static const double dismissDistance = 110;

  /// The speed (kit units per second) of a flick that closes the picture whatever the distance.
  static const double dismissVelocity = 700;

  const MomentDetailstScreen(
      {super.key,
      required this.momentBloc,
      required this.momentId,
      required this.type,
      this.imageIndex,
      required this.currentMoment,
      required this.currentMomentIndex,
      this.onComment,
      this.onShare,
      this.backdrop});

  @override
  State<MomentDetailstScreen> createState() => _MomentDetailstScreenState();
}

class _MomentDetailstScreenState extends State<MomentDetailstScreen> with TickerProviderStateMixin {
  int currentPage = 0;
  late final PageController _pages;
  late final List<TransformationController> _zoom;
  late final AnimationController _settle = AnimationController(vsync: this, duration: const Duration(milliseconds: 220));

  double _offset = 0;
  bool _dragging = false;
  bool _tracking = false;
  int _pointers = 0;
  Offset _start = Offset.zero;
  double _velocity = 0;
  Duration _lastStamp = Duration.zero;
  Animation<double>? _settleTween;

  @override
  void initState() {
    super.initState();
    currentPage = widget.imageIndex ?? 0;
    _pages = PageController(initialPage: currentPage);
    _zoom = [for (final _ in widget.currentMoment.images) TransformationController()];
    _settle.addListener(() {
      if (_settleTween != null) setState(() => _offset = _settleTween!.value);
    });
  }

  @override
  void dispose() {
    _settle.dispose();
    _pages.dispose();
    for (final c in _zoom) {
      c.dispose();
    }
    super.dispose();
  }

  bool get _zoomed => currentPage < _zoom.length && _zoom[currentPage].value.getMaxScaleOnAxis() > 1.02;

  double get _screenHeight => MediaQuery.sizeOf(context).height;

  /// 1 with the picture in place, going down to 0 as it is dragged away.
  double get _presence => (1 - (_offset.abs() / (_screenHeight * 0.45))).clamp(0.0, 1.0);

  void _down(PointerDownEvent e) {
    _pointers++;
    if (_pointers == 1) {
      _settle.stop();
      _tracking = true;
      _start = e.position;
      _velocity = 0;
      _lastStamp = e.timeStamp;
    } else {
      _tracking = false;
      if (_dragging) _finish();
    }
  }

  void _move(PointerMoveEvent e) {
    if (!_tracking || _pointers != 1 || _zoomed) return;
    final d = e.position - _start;
    if (!_dragging) {
      const slop = 14.0;
      if (d.dy.abs() > slop && d.dy.abs() > d.dx.abs() * 1.5) {
        _dragging = true;
      } else {
        return;
      }
    }
    final dt = (e.timeStamp - _lastStamp).inMicroseconds / 1e6;
    if (dt > 0) _velocity = _velocity * 0.6 + (e.delta.dy / dt) * 0.4;
    _lastStamp = e.timeStamp;
    setState(() => _offset = d.dy);
  }

  void _up(PointerEvent e) {
    _pointers = (_pointers - 1).clamp(0, 10);
    if (_dragging && _pointers == 0) _finish();
    if (_pointers == 0) _tracking = false;
  }

  void _finish() {
    _dragging = false;
    final bool flick = _velocity.abs() > MomentDetailstScreen.dismissVelocity.h && _velocity.sign == _offset.sign;
    final bool far = _offset.abs() > MomentDetailstScreen.dismissDistance.h;
    final bool leave = far || flick;
    final double to = leave ? (_offset >= 0 ? 1 : -1) * _screenHeight : 0;
    _settleTween = Tween<double>(begin: _offset, end: to).animate(CurvedAnimation(parent: _settle, curve: leave ? Curves.easeIn : Curves.easeOut));
    _settle.forward(from: 0).whenComplete(() {
      if (leave && mounted) Navigator.of(context).pop();
    });
  }

  MomentEntity _live(MomentStates state) {
    final list = widget.type == MomentType.popular
        ? state.moments
        : widget.type == MomentType.search
            ? state.searchMoments
            : state.myMoments;
    return widget.currentMomentIndex < list.length && list[widget.currentMomentIndex].momentId == widget.momentId
        ? list[widget.currentMomentIndex]
        : widget.currentMoment;
  }

  void _like(MomentEntity m) {
    widget.momentBloc.add(LikeMomentData(momentId: m.momentId.toString()));
    widget.momentBloc.add(UpdateIsLikeEvent(
      momentId: m.momentId,
      type: widget.type,
      isLike: !m.isLike,
      likeNum: m.isLike ? m.likeNum - 1 : m.likeNum + 1,
    ));
  }

  Widget _round(Key key, Widget icon, VoidCallback onTap) => GestureDetector(
        key: key,
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          width: 44.w,
          height: 44.w,
          margin: EdgeInsetsDirectional.only(start: AppSpace.sm.w),
          decoration: BoxDecoration(color: AppRole.coverGlass, shape: BoxShape.circle),
          child: Center(child: icon),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MomentBloc, MomentStates>(
      bloc: widget.momentBloc,
      buildWhen: (prev, curr) => prev.moments != curr.moments || prev.searchMoments != curr.searchMoments || prev.myMoments != curr.myMoments,
      builder: (context, state) {
        final m = _live(state);
        final bool mine = MyDataModel.getInstance().id.toString() == m.userId.toString();
        final bool followed = m.isFollow || m.isFollowingAuthor;
        final double chrome = _presence;
        final double bottomInset = MediaQuery.paddingOf(context).bottom;
        final double topInset = MediaQuery.paddingOf(context).top;
        final closeCircle = Container(
          width: 44.w,
          height: 44.w,
          decoration: BoxDecoration(color: AppRole.coverGlass, shape: BoxShape.circle),
          child: Center(child: AppSvgIcon(AppSvg.close, color: AppRole.onCover)),
        );
        return hostMomentGifts(
          child: Material(
            type: MaterialType.transparency,
            child: Listener(
              onPointerDown: _down,
              onPointerMove: _move,
              onPointerUp: _up,
              onPointerCancel: _up,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  ColoredBox(key: const ValueKey('moment_viewer_backdrop'), color: (widget.backdrop ?? AppRole.coverBlack).withValues(alpha: chrome)),
                  Transform.translate(
                    key: const ValueKey('moment_viewer_picture'),
                    offset: Offset(0, _offset),
                    child: PageView.builder(
                      itemCount: m.images.length,
                      controller: _pages,
                      onPageChanged: (index) => setState(() => currentPage = index),
                      itemBuilder: (context, index) => InteractiveViewer(
                        transformationController: _zoom[index],
                        child: ImageViewWidget(
                          url: m.images[index].image,
                          isLocal: m.images[index].isLocal,
                          boxFit: BoxFit.contain,
                          width: double.infinity,
                        ),
                      ),
                    ),
                  ),
                  Opacity(
                    opacity: chrome,
                    child: IgnorePointer(
                      ignoring: _dragging,
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          // the dark under the words and the buttons (bottom) and under the close mark and the counter (top)
                          Positioned(
                            left: 0,
                            right: 0,
                            bottom: 0,
                            height: 300.h + bottomInset,
                            child: DecoratedBox(
                              key: const ValueKey('moment_viewer_bottom_scrim'),
                              decoration: BoxDecoration(
                                gradient: LinearGradient(
                                  begin: Alignment.bottomCenter,
                                  end: Alignment.topCenter,
                                  colors: [AppRole.shadow(0.86), AppRole.shadow(0.55), AppRole.shadow(0)],
                                  stops: const [0, 0.55, 1],
                                ),
                              ),
                            ),
                          ),
                          Positioned(
                            left: 0,
                            right: 0,
                            top: 0,
                            height: 96.h + topInset,
                            child: DecoratedBox(
                              decoration: BoxDecoration(
                                gradient: LinearGradient(
                                  begin: Alignment.topCenter,
                                  end: Alignment.bottomCenter,
                                  colors: [AppRole.shadow(0.55), AppRole.shadow(0)],
                                ),
                              ),
                            ),
                          ),
                          Positioned(
                            top: topInset + AppSpace.xs.h,
                            left: AppSpace.sm.w,
                            right: AppSpace.sm.w,
                            height: 48.h,
                            child: Row(
                              children: [
                                GestureDetector(
                                  key: const ValueKey('moment_viewer_close'),
                                  behavior: HitTestBehavior.opaque,
                                  onTap: () => Navigator.of(context).maybePop(),
                                  child: closeCircle,
                                ),
                                Expanded(
                                  child: Text(
                                    '${currentPage + 1}/${m.images.length}',
                                    key: const ValueKey('moment_viewer_counter'),
                                    textAlign: TextAlign.center,
                                    style: AppText.title(context).colorExt(AppRole.onCover),
                                  ),
                                ),
                                // the same size on the other side keeps the counter in the middle
                                ExcludeSemantics(child: Visibility(visible: false, maintainSize: true, maintainAnimation: true, maintainState: true, child: closeCircle)),
                              ],
                            ),
                          ),
                          Positioned(
                            left: 0,
                            right: 0,
                            bottom: 0,
                            child: SafeArea(
                              top: false,
                              child: Padding(
                              padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w, end: AppSpace.lg.w, bottom: AppSpace.md.h),
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      GestureDetector(
                                        behavior: HitTestBehavior.opaque,
                                        onTap: () => Methods().userProfileNavigator(context: context, userId: '${m.userId}'),
                                        child: Row(
                                          mainAxisSize: MainAxisSize.min,
                                          children: [
                                            UserImage(image: m.userImage, displayName: m.userName, imageSize: 36.w),
                                            AppSpace.sm.wBox,
                                            ConstrainedBox(
                                              constraints: BoxConstraints(maxWidth: 160.w),
                                              child: Text(m.userName, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.body(context, color: AppRole.onCover).w700),
                                            ),
                                            AppSpace.sm.wBox,
                                            GenderWidget(age: m.age, gender: m.gender),
                                          ],
                                        ),
                                      ),
                                      const Spacer(),
                                      if (!mine && !followed)
                                        MomentFollowPill(
                                          label: MomentStrings.follow.tr(),
                                          onCover: true,
                                          onTap: () => widget.momentBloc.add(MomentFollowEvent(momentId: m.momentId, currentMoment: m, userID: m.userId)),
                                        ),
                                    ],
                                  ),
                                  if (m.moment.isNotEmpty) ...[
                                    AppSpace.sm.hBox,
                                    _Caption(text: m.moment),
                                  ],
                                  // the words sit 96 above the bottom edge (the action row, 44 high with its 12 below, takes the rest)
                                  AppSpace.section.hBox,
                                  Row(
                                    children: [
                                      if (momentHasGifts)
                                        MomentGiftButton(
                                          onCover: true,
                                          count: m.giftsCount,
                                          onTap: mine ? null : () => openGiftsOfMoment(context, widget.momentBloc, () => _live(widget.momentBloc.state)),
                                        ),
                                      const Spacer(),
                                      _round(
                                        const ValueKey('moment_viewer_like'),
                                        AppSvgIcon(m.isLike ? AppSvg.heartFilled : AppSvg.heart, color: m.isLike ? AppRole.danger : AppRole.onCover),
                                        () => _like(m),
                                      ),
                                      if (widget.onComment != null)
                                        _round(const ValueKey('moment_viewer_comment'), AppSvgIcon(AppSvg.comment, color: AppRole.onCover), () {
                                          Navigator.of(context).pop();
                                          widget.onComment!();
                                        }),
                                      if (widget.onShare != null) _round(const ValueKey('moment_viewer_share'), AppSvgIcon(AppSvg.share, color: AppRole.onCover), widget.onShare!),
                                    ],
                                  ),
                                ],
                              ),
                            ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

/// The words of the moment over the picture: white, three lines, and "Show more" (which opens the rest) when there is more.
class _Caption extends StatefulWidget {
  const _Caption({required this.text});

  final String text;

  @override
  State<_Caption> createState() => _CaptionState();
}

class _CaptionState extends State<_Caption> {
  bool _open = false;

  @override
  Widget build(BuildContext context) {
    final style = AppText.body(context, color: AppRole.onCover).copyWith(height: 22 / 15);
    final text = isolateByFirstStrong(widget.text);
    return LayoutBuilder(builder: (context, box) {
      final painter = TextPainter(text: TextSpan(text: text, style: style), maxLines: 3, textDirection: Directionality.of(context))..layout(maxWidth: box.maxWidth);
      final bool more = painter.didExceedMaxLines;
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(text, key: const ValueKey('moment_viewer_caption'), maxLines: _open ? null : 3, overflow: _open ? TextOverflow.visible : TextOverflow.ellipsis, style: style),
          if (more && !_open)
            GestureDetector(
              key: const ValueKey('moment_viewer_more'),
              behavior: HitTestBehavior.opaque,
              onTap: () => setState(() => _open = true),
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
                child: Text(MomentStrings.showMore.tr(), style: AppText.preview(context, color: AppRole.onCover).w700),
              ),
            ),
        ],
      );
    });
  }
}
