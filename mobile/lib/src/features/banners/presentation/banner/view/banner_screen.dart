import 'package:general/src/components/event_card/event_card.dart';
import 'package:general/src/features/banners/banners_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/presentation/banner/banner_bloc/banner_bloc.dart';
import 'package:general/src/features/banners/presentation/banner/banner_bloc/banner_event.dart';

import 'package:general/src/features/banners/presentation/banner/banner_bloc/banner_state.dart';

class BannerScreen extends StatefulWidget {
  const BannerScreen({super.key});

  @override
  State<BannerScreen> createState() => _BannerScreenState();
}

class _BannerScreenState extends State<BannerScreen> {
  @override
  void initState() {
    super.initState();
    di<BannerBloc>().add(StartCountdownEvent());
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<BannerBloc, BannerState>(
      bloc: di<BannerBloc>(),
      buildWhen: (prev, curr) =>
          prev.bannerEntity != curr.bannerEntity ||
          prev.countdown != curr.countdown,
      builder: (context, state) =>
          state.bannerEntity == null ? const SizedBox.shrink() : BannerView(state: state),
    );
  }
}


class _SkipButton extends StatelessWidget {
  final int countdown;

  const _SkipButton({required this.countdown});

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Align(
        alignment: AlignmentDirectional.topEnd,
        child: Padding(
          padding: EdgeInsetsDirectional.all(AppSpace.md.w),
          child: AppButton(
            label: BannersStrings.skip,
            leading: TextWidget('$countdown', isTranslate: false, style: AppText.title(context)),
            variant: AppButtonVariant.secondary,
            size: AppButtonSize.sm,
            expand: false,
            onPressed: () => di<BannerBloc>().add(OnSkipEvent()),
          ),
        ),
      ),
    );
  }
}

/// The opening banner: its image, the previous winner of the event it announces (the event add-on that owns this kind of event says where
/// the avatar sits, or lays the whole banner out itself; the base has a default) and the skip button.
class BannerView extends StatelessWidget {
  final BannerState state;

  const BannerView({super.key, required this.state});

  @override
  Widget build(BuildContext context) {
    final banner = state.bannerEntity!;
    final card = homeEventCardForArt(banner.eventType);
    final layers = card?.artLayers?.call(
      context,
      HomeEventCardData(
        image: banner.imageUrl,
        avatar: banner.cpImage1,
        secondAvatar: banner.cpImage2,
        name: banner.cpName1,
        secondName: banner.cpName2,
      ),
    );

    return Material(
      child: Stack(
        alignment: AlignmentDirectional.center,
        children: [
          if (layers != null)
            ...layers.beneath
          else if (banner.userEventWinner.isNotEmpty)
            Positioned(
              bottom: card?.artBottom?.call() ?? 200.h,
              child: UserImage(
                image: banner.userEventWinner,
                imageSize: card?.artImageSize?.call() ?? 130.w,
                borderRadius: BorderRadius.circular(AppRadius.full),
              ),
            ),
          if (banner.imageUrl.isNotEmpty)
            SizedBox(
              width: ScreenUtil().screenWidth,
              height: ScreenUtil().screenHeight,
              child: ImageViewWidget(
                height: ScreenUtil().screenHeight,
                width: ScreenUtil().screenWidth,
                url: EndPoints.getImage(banner.imageUrl),
                detectError: () => di<BannerBloc>().add(OnSkipEvent()),
              ),
            ),
          if (layers != null) ...layers.above,
          _SkipButton(countdown: state.countdown),
        ],
      ),
    );
  }
}
