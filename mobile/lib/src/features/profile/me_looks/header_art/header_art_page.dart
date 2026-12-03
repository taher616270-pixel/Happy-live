import 'package:general/src/features/profile/presentation/common/profile_identity_subject.dart';
import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/features/profile/me_looks/me_blocked_list.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/header_art/me_wallet_button.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';

import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/components/person_look/avatar_overlay_metrics.dart';
import 'package:general/src/features/profile/me_looks/me_menu_table.dart';

/// The header-art look of the "me" tab: the animated header art with the icon grids over it.
/// Replaces the base "me" page through the theme slot.
class HeaderArtMePage extends StatelessWidget {
  const HeaderArtMePage({super.key});

  @override
  Widget build(BuildContext context) {
    return BackgroundImgWidget(
      headerMode: HeaderMode.main,
      child: Scaffold(
        // The opaque page fill must step aside for a chosen top bar.
        backgroundColor: BackgroundImgWidget.pageFillUnderHeaderBand(
          ColorManager.background,
        ),
        body: SafeArea(
          top: false,
          child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
            bloc: di<FetchUserDataBloc>(),
            buildWhen: (prev, curr) =>
                prev.reqState != curr.reqState ||
                prev.userEntity != curr.userEntity,
            builder: (context, state) {
              return RefreshIndicatorWidget(
                onRefresh: () async {
                  di<FetchUserDataBloc>().add(
                    const FetchMyDataEvent(isLoading: false),
                  );
                  await Places.call('wallet.balance', {'op': 'refresh'}).timeout(const Duration(seconds: 15), onTimeout: () => null);
                },
                child: Stack(
                  children: [
                    ShowSVGA(
                      svgaAssetPath: MeAssets.bgMine,
                      height: 400.h,
                      width: ScreenUtil().screenWidth,
                      fit: BoxFit.fitWidth,
                    ),
                    AppAsyncView(
                      reqState: state.reqState,
                      title: "",
                      subTitle: "",
                      onTap: () => di<FetchUserDataBloc>()
                          .add(const FetchMyDataEvent(isLoading: false)),
                      child: _HeaderArtMeBody(
                          data: state.userEntity ?? const MyDataEntity()),
                    ),
                  ],
                ),
              );
            },
          ),
        ),
      ),
    );
  }
}

class _HeaderArtNameRow extends StatelessWidget {
  const _HeaderArtNameRow({super.key, required this.user});
  final UserEntity user;

  @override
  Widget build(BuildContext context) {
    final isVip = UserLook.of(user.extras).shimmers;
    final vipColor = UserLook.of(user.extras).nameTint ?? ColorManager.textPrimary;
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        FittedBox(
          child: GradientNameText(
            width: 200.w,
            shimmer: isVip,
            text: '${user.name}',
            color: vipColor,
            mainAxisAlignment: MainAxisAlignment.start,
            textAlign: TextAlign.center,
            textStyle:
                context.bodyMedium.w600.size(17).colorExt(vipColor),
          ),
        ),
        const ProfileHeaderActions(),
      ],
    );
  }
}

class _HeaderArtIdRow extends StatelessWidget {
  const _HeaderArtIdRow({super.key, required this.user});
  final UserEntity user;

  @override
  Widget build(BuildContext context) {
    final String? rawColor = user.imageColorEntity?.color;
    final Color resolvedColor =
        Methods.safeHexColor(rawColor) ?? ColorManager.secondaryText;
    return DecoratedIdView(
      value: user.shownId,
      color: rawColor,
      animation: user.imageColorEntity?.animation,
      mainAxisAlignment: MainAxisAlignment.center,
      plainColor: ColorManager.secondaryText,
      textStyle: context.bodyMedium.w500
          .colorExt(resolvedColor)
          .copyWith(height: 0.1, fontSize: 14.sp),
    );
  }
}

class _HeaderArtMeBody extends StatelessWidget {
  const _HeaderArtMeBody({required this.data});
  final MyDataEntity data;

  List<IconModel> getFirstIcons() {
    final List<IconModel> icons = [];

    // Rows other features put into the menu: the ones that name a spot go to
    // it, the rest go after the base rows.
    List<IconModel> rowsAt(MeMenuSpot spot) => [
          for (final entry
              in meMenuEntriesAt(MeMenuSkin.headerArt, spot))
            if (navKey.currentContext == null ||
                entry.visible?.call(navKey.currentContext!) != false)
              IconModel(
                title: meMenuTitle(entry, MeMenuSkin.headerArt),
                iconBuilder: meMenuIcon(entry, MeMenuSkin.headerArt),
                onTap: () {
                  final c = navKey.currentContext;
                  if (c != null) entry.onTap(c);
                },
              ),
        ];
    icons
      ..insertAll(0, rowsAt(MeMenuSpot.first))
      ..addAll(rowsAt(MeMenuSpot.standard));

    return icons;
  }

  static final List<IconModel> _secondIcons = [
    IconModel(
      icon: MeAssets.icMeSettings,
      title: StringManager.settings,
      onTap: () {
        navKey.currentContext?.pushNamedRoute(Routes.settingsScreen);
      },
    ),
  ];

  @override
  Widget build(BuildContext context) {
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(
      data,
    );
    return SingleChildScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          80.hBox,
          InkWell(
            onTap: () => Methods().userProfileNavigator(
              context: context,
              user_: user,
              userId:
                  user.id.toString() == MyDataModel.getInstance().id.toString()
                      ? null
                      : user.id.toString(),
            ),
            child: UserImage(
              key: const ValueKey("profile_image_header_art"),
              imageSize: 75.w,
              borderRadius: 60.radius,
              boxFit: BoxFit.cover,
              displayName: user.name ?? '',
              overlay: user.extras.text('frame'),
              overlayType: user.extras.text('frame_type'),
              overlaySize: AvatarOverlayMetrics.overlayFor(75.w),
              image: EndPoints.getImage(user.profile?.image ?? ''),
            ),
          ),
          _HeaderArtNameRow(key: const ValueKey("user_name_header_art"), user: user),
          2.5.hBox,
          _HeaderArtIdRow(key: const ValueKey("id_header_art"), user: user),
          IdentityTags(subject: profileIdentitySubject(user), topGap: AppSpace.sm.h, alignment: WrapAlignment.center),
          20.hBox,
          PlaceView('profile.stats_row', args: {
            'user': user,
            'isMyProfile': true,
            'countFontSize': 18.0,
            'titleFontSize': 12.0,
            'titleWeight': FontWeight.w400,
            'textColor': ColorManager.textPrimary,
          }),
          20.hBox,
          _FirstCardOnNewProfile(firstIcons: getFirstIcons()),
          30.hBox,
          _SecondCardOnNewProfile(
            secondIcons: [
              if (meBlockedListEntry() case final blocked?)
                IconModel(
                  icon: MeAssets.icMeBlack,
                  title: blocked.titleKey,
                  onTap: () {
                    final c = navKey.currentContext;
                    if (c != null) blocked.onTap(c);
                  },
                ),
              ..._secondIcons,
            ],
          ),
          10.hBox,
        ],
      ),
    );
  }
}

class _SecondCardOnNewProfile extends StatelessWidget {
  const _SecondCardOnNewProfile({required List<IconModel> secondIcons})
      : _secondIcons = secondIcons;

  final List<IconModel> _secondIcons;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: ScreenUtil().screenWidth,
      margin: context.paddingSymmetric(horizontal: 17.5),
      padding: context.paddingSymmetric(horizontal: 10, vertical: 20),
      decoration: ColorManager.cardDecoration(
        borderRadius: 15.radius,
      ),
      child: Wrap(
        spacing: 20.w,
        runSpacing: 25.h,
        alignment: WrapAlignment.spaceBetween,
        children: List.generate(_secondIcons.length, (index) {
          return InkWell(
            onTap: _secondIcons[index].onTap,
            child: SizedBox(
              width: 65.w,
              child: Column(
                children: [
                  ImageWidget(
                    height: 35.h,
                    width: 35.w,
                    image: _secondIcons[index].icon,
                  ),
                  5.hBox,
                  FittedBox(
                    child: TextWidget(
                      _secondIcons[index].title,
                      textAlign: TextAlign.center,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodyMedium
                          .size(12)
                          .colorExt(ColorManager.secondaryText),
                    ),
                  ),
                ],
              ),
            ),
          );
        }).toList(),
      ),
    );
  }
}

class _FirstCardOnNewProfile extends StatelessWidget {
  const _FirstCardOnNewProfile({required List<IconModel> firstIcons})
      : _firstIcons = firstIcons;

  final List<IconModel> _firstIcons;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Directionality(
          textDirection: TextDirection.ltr,
          child: Container(
            height: 55.h,
            width: ScreenUtil().screenWidth,
            margin: context.paddingSymmetric(horizontal: 17.5),
            clipBehavior: Clip.none,
            decoration: BoxDecoration(
              color: ColorManager.surfaceCardColor,
              borderRadius: BorderRadius.only(
                topLeft: 15.radiusCircular,
                topRight: 15.radiusCircular,
              ),
              image: DecorationImage(
                fit: BoxFit.fitWidth,
                image: AssetImage(MeAssets.bgMineWallet1),
              ),
            ),
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                Positioned(
                  top: -20.h,
                  left: 10.w,
                  child: ImageWidget(
                    height: 110.h,
                    width: 110.w,
                    boxFit: BoxFit.cover,
                    image: MeAssets.bgMineWallet2,
                  ),
                ),
                Positioned.fill(
                  left: ScreenUtil().screenWidth / 3.0,
                  right: 15.w,
                  child: MeWalletRow(
                    title: MeStrings.myWallet.tr(),
                    buttonLabel: MeStrings.viewWallet,
                    onPressed: () => Places.call('wallet.open', {'context': context}),
                    buttonColor: AppRole.surface,
                    buttonLabelColor: AppRole.warning,
                  ),
                ),
              ],
            ),
          ),
        ),
        Container(
          width: ScreenUtil().screenWidth,
          margin: context.paddingSymmetric(horizontal: 17.5),
          padding: context.paddingSymmetric(horizontal: 10, vertical: 20),
          decoration: ColorManager.cardDecoration(
            borderRadius: BorderRadius.only(
              bottomLeft: 15.radiusCircular,
              bottomRight: 15.radiusCircular,
            ),
          ),
          child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
            bloc: di<FetchUserDataBloc>(),
            buildWhen: (prev, curr) =>
                prev.userEntity?.extras != curr.userEntity?.extras,
            builder: (context, state) {
              final icons = _firstIcons;
              return Wrap(
                spacing: 15.w,
                runSpacing: 25.h,
                alignment: WrapAlignment.spaceBetween,
                children: List.generate(icons.length, (index) {
                  return InkWell(
                    onTap: icons[index].onTap,
                    child: SizedBox(
                      width: 65.w,
                      child: Column(
                        children: [
                          Stack(
                            clipBehavior: Clip.none,
                            children: [
                              if (icons[index].iconBuilder != null)
                                SizedBox(
                                  height: 40.h,
                                  // Same width the first icon always had.
                                  width: index == 0 ? 35.w : 40.w,
                                  child: icons[index].iconBuilder!(context),
                                )
                              else
                                ImageWidget(
                                  height: 40.h,
                                  width: index == 0 ? 35.w : 40.w,
                                  image: icons[index].icon,
                                ),
                              if (icons[index].title.toLowerCase() == "vip")
                                if (!UserLook.of(MyDataModel.getInstance().extras).exists)
                                  Positioned(
                                    left: 30.w,
                                    child: Container(
                                      padding: context.paddingSymmetric(
                                        horizontal: 5.5,
                                        vertical: 2.5,
                                      ),
                                      decoration: BoxDecoration(
                                        color: AppRole.danger,
                                        borderRadius: 30.radius,
                                      ),
                                      child: TextWidget(
                                        MeStrings.become,
                                        style: context.bodyMedium
                                            .colorExt(ColorManager.textPrimary)
                                            .size(10),
                                      ),
                                    ),
                                  ),
                            ],
                          ),
                          5.hBox,
                          FittedBox(
                            child: TextWidget(
                              icons[index].title,
                              textAlign: TextAlign.center,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: context.bodyMedium.size(12).colorExt(
                                    ColorManager.secondaryText,
                                  ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                }).toList(),
              );
            },
          ),
        ),
      ],
    );
  }
}

class IconModel extends Equatable {
  final String icon, title;
  final VoidCallback onTap;

  /// Set by a feature's [ProfileMenuEntry]; when present it draws instead of
  /// the [icon] asset.
  final WidgetBuilder? iconBuilder;

  const IconModel({
    this.icon = '',
    required this.title,
    required this.onTap,
    this.iconBuilder,
  });

  @override
  List<Object?> get props => [icon, title, onTap, iconBuilder];
}
