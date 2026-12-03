import 'package:general/src/core/base/app_window.dart';
import 'package:general/src/features/gift/presentation/view/component/gift_banners/gift_banner_widget.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_bloc.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_state.dart';

/// The gift banners the app shell draws above every screen. [onOpen] takes
/// the banner's data and carries the viewer into the place it came from.
class GiftBanners {
  const GiftBanners._();

  /// Normal expensive-gift banner. Drawn even on the screens that keep other
  /// banners away; only the floating window hides it.
  static Widget normal(
      BuildContext context, void Function(Map<String, dynamic> data) onOpen) {
    return BlocBuilder<ShowBannersBloc, ShowBannersState>(
      bloc: di<ShowBannersBloc>(),
      buildWhen: (prev, curr) => prev != curr,
      builder: (_, state) {
        final data = state.bannerData?['gift'];
        if (data == null ||
            data.isEmpty ||
            state.bannerData?['bannerType'] != 'normal' ||
            AppWindow.floating.value) {
          return const SizedBox();
        }
        return PositionedDirectional(
          start: 20.w,
          end: 20.w,
          top: 45.h,
          child: MultiTapCard(
            onTap: () => onOpen(data),
            // Unique key per enqueued banner: a fresh State and animation for
            // each, so two rapid gifts never collapse into one banner.
            child: GiftBannerWidgetNew(
              key: ValueKey('gift_${data['_seq'] ?? data['_ts']}'),
              giftPrice: data['num_gift'].toString(),
              sendImage: data['s_image'] ?? '',
              receiverImage: data['r_image'] ?? '',
              giftImage: data['gift_img'] ?? '',
              isPassword: data['is_password'] ?? false,
              speed: data['speed'] ?? 'normal',
              bannerImage: '${data['banner_img'] ?? ''}',
              bannerType: '${data['banner_type'] ?? ''}',
            ),
          ),
        );
      },
    );
  }
}
