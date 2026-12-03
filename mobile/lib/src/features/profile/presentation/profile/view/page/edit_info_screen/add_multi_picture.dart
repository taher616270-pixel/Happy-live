part of 'edit_profile_screen.dart';

class AddMultiPicture extends StatelessWidget {
  final bool? isInProfile;

  const AddMultiPicture({super.key, this.isInProfile});

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<EditInformationBloc, EditInformationState>(
      bloc: di<EditInformationBloc>(),
      listener: (context, state) {
        if (!context.mounted || !(ModalRoute.of(context)?.isCurrent ?? false)) {
          return;
        }
        if (state.requestState.isLoaded) {
          di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
          AppToast.success(context, state.message);
          di<EditInformationBloc>().add(const InitialStateEvent());
        }

        if (state.requestState == RequestState.error) {
          AppToast.error(context, state.message);
        }
      },
      builder: (context, _) {
        return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
          bloc: di<FetchUserDataBloc>(),
          buildWhen: (prev, curr) => prev.userEntity != curr.userEntity,
          builder: (context, state) {
            final me = state.userEntity ?? MyDataModel.getInstance();
            final profileImages = me.multiImages ?? [];
            return PopScope(
              canPop: true,
              onPopInvokedWithResult: (didPop, result) async {
                WidgetsBinding.instance.addPostFrameCallback((_) {
                  if (isInProfile ?? false) {
                    context.popRoute();
                  } else {}
                });
              },
              child: AppScaffold(
                extendBodyBehindAppBar: false,
                title: ProfileStrings.personalInformation.tr(),
                body: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: AppSpace.md,
                    vertical: AppSpace.md,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      AspectRatio(
                        aspectRatio: 1,
                        child: Column(
                          children: [
                            Expanded(
                              flex: 2,
                              child: Row(
                                children: [
                                  Expanded(
                                    flex: 2,
                                    child: ImageTile(
                                      index: 0,
                                      topThreeCards: true,
                                      label: ProfileStrings.coverPhoto.tr(),
                                      isUrl: profileImages.isNotEmpty,
                                      imageUrl:
                                          profileImages.isNotEmpty
                                              ? profileImages[0].img
                                              : null,
                                      multiImagesEntity:
                                          profileImages.isNotEmpty
                                              ? profileImages[0]
                                              : null,
                                      isLarge: true,
                                    ),
                                  ),
                                  8.wBox,
                                  Expanded(
                                    flex: 1,
                                    child: Column(
                                      children: [
                                        Expanded(
                                          child: ImageTile(
                                            index: 1,
                                            topThreeCards: true,
                                            isUrl: profileImages.length > 1,
                                            imageUrl:
                                                profileImages.length > 1
                                                    ? profileImages[1].img
                                                    : null,
                                            multiImagesEntity:
                                                profileImages.length > 1
                                                    ? profileImages[1]
                                                    : null,
                                            label: ProfileStrings.life.tr(),
                                            isLarge: false,
                                          ),
                                        ),
                                        8.hBox,
                                        Expanded(
                                          child: ImageTile(
                                            index: 2,
                                            topThreeCards: true,
                                            isUrl: profileImages.length > 2,
                                            imageUrl:
                                                profileImages.length > 2
                                                    ? profileImages[2].img
                                                    : null,
                                            multiImagesEntity:
                                                profileImages.length > 2
                                                    ? profileImages[2]
                                                    : null,
                                            label: ProfileStrings.travel.tr(),
                                            isLarge: false,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            8.hBox,
                            Expanded(
                              flex: 1,
                              child: Row(
                                children: [
                                  Expanded(
                                    child: ImageTile(
                                      index: 3,
                                      topThreeCards: false,
                                      isUrl: profileImages.length > 3,
                                      imageUrl:
                                          profileImages.length > 3
                                              ? profileImages[3].img
                                              : null,
                                      multiImagesEntity:
                                          profileImages.length > 3
                                              ? profileImages[3]
                                              : null,
                                      label: '',
                                      isLarge: false,
                                    ),
                                  ),
                                  8.wBox,
                                  Expanded(
                                    child: ImageTile(
                                      index: 4,
                                      topThreeCards: false,
                                      isUrl: profileImages.length > 4,
                                      imageUrl:
                                          profileImages.length > 4
                                              ? profileImages[4].img
                                              : null,
                                      multiImagesEntity:
                                          profileImages.length > 4
                                              ? profileImages[4]
                                              : null,
                                      label: '',
                                      isLarge: false,
                                    ),
                                  ),
                                  8.wBox,
                                  Expanded(
                                    child: ImageTile(
                                      index: 5,
                                      topThreeCards: false,
                                      isUrl: profileImages.length > 5,
                                      imageUrl:
                                          profileImages.length > 5
                                              ? profileImages[5].img
                                              : null,
                                      multiImagesEntity:
                                          profileImages.length > 5
                                              ? profileImages[5]
                                              : null,
                                      label: '',
                                      isLarge: false,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                      15.hBox,
                      TextWidget(
                        ProfileStrings.basicInformation.tr(),
                        style: context.bodyMedium
                            .colorExt(AppRole.textSecondary)
                            .size(14),
                      ),
                      8.hBox,
                      GestureDetector(
                        onTap: () {
                          context.pushNamedRoute(
                            ProfileRoutes.editProfile,
                            arguments: MyDataModel.getInstance(),
                          );
                        },
                        child: AppCard(
                          child: Padding(
                            padding: context.paddingAll(12),
                            child: Row(
                              children: [
                                10.wBox,
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      5.hBox,
                                      Row(
                                        children: [
                                          UserImage(
                                            image: EndPoints.getImage(
                                              me.profile?.image ?? '',
                                            ),
                                            displayName: me.name,
                                            imageSize: 50.w,
                                            borderRadius: 25.w.radius,
                                          ),
                                          12.wBox,
                                          Expanded(
                                            child: Text(
                                              me.name ?? '',
                                              style: context.bodyMedium.bold
                                                  .size(15),
                                            ),
                                          ),
                                        ],
                                      ),
                                      15.hBox,
                                      TextWidget(
                                        (me.bio ?? '') != ''
                                            ? me.bio ?? ''
                                            : ProfileStrings.bio.tr(),
                                        style: context.bodyMedium
                                            .colorExt(
                                              (me.bio ?? '') != ''
                                                  ? ColorManager.textPrimary
                                                  : AppRole.textSecondary,
                                            )
                                            .size(15),
                                      ),
                                      5.hBox,
                                    ],
                                  ),
                                ),
                                Icon(
                                  Icons.arrow_forward_ios,
                                  size: 16,
                                  color: AppRole.textSecondary,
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
            );
          },
        );
      },
    );
  }
}

class ImageTile extends StatelessWidget {
  const ImageTile({
    super.key,
    required this.label,
    required this.isLarge,
    this.imageUrl,
    required this.isUrl,
    required this.index,
    this.multiImagesEntity,
    required this.topThreeCards,
  });

  final String label;
  final MultiImagesEntity? multiImagesEntity;
  final String? imageUrl;
  final bool isLarge;
  final bool isUrl;
  final int index;
  final bool topThreeCards;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () {
        final bloc = di<EditInformationBloc>();
        showAppOptionsSheet(
          context,
          subtitle: ProfileSizeHint.cover(),
          options: [
            AppSheetOption(
              icon: Icons.photo_camera_outlined,
              label: StringManager.takePhoto.tr(),
              onTap:
                  () => bloc.add(
                    PickCoverImageEvent(
                      fromCamera: true,
                      isReplace: isUrl,
                      previousImageId: isUrl ? multiImagesEntity?.id : null,
                    ),
                  ),
            ),
            AppSheetOption(
              icon: Icons.photo_library_outlined,
              label: StringManager.selectFromAlbum.tr(),
              onTap:
                  () => bloc.add(
                    PickCoverImageEvent(
                      fromCamera: false,
                      isReplace: isUrl,
                      previousImageId: isUrl ? multiImagesEntity?.id : null,
                      multiple: !isUrl,
                    ),
                  ),
            ),
            if (isUrl && multiImagesEntity != null)
              AppSheetOption(
                icon: Icons.delete_outline,
                label: StringManager.delete.tr(),
                danger: true,
                onTap:
                    () => bloc.add(
                      DeleteCoverImageEvent(imageId: multiImagesEntity!.id),
                    ),
              ),
          ],
        );
      },
      child: Stack(
        fit: StackFit.expand,
        children: [
          ClipRRect(
            borderRadius: 8.radius,
            child: Container(
              decoration: BoxDecoration(
                color: ColorManager.surfaceCardColor,
                borderRadius: 8.radius,
                border: Border.all(color: AppRole.border),
              ),
              child:
                  isUrl
                      ? ColorFiltered(
                        colorFilter: ColorFilter.mode(
                          AppRole.shadow(0.30),
                          BlendMode.darken,
                        ),
                        child: ImageViewWidget(
                          url: EndPoints.getImage(imageUrl),
                          boxFit: BoxFit.cover,
                        ),
                      )
                      : Center(
                        child: Container(
                          decoration: BoxDecoration(
                            color:
                                topThreeCards
                                    ? ColorManager.transparent
                                    : ColorManager.surfaceCardColor,
                            borderRadius: 5.radius,
                          ),
                          child: ImageWidget(
                            image: ProfileAssets.plusIcon2,
                            width: 25,
                            height: 25,
                            color:
                                topThreeCards
                                    ? AppRole.actionInk
                                    : AppRole.textSecondary.withValues(
                                      alpha: (0.45),
                                    ),
                            boxFit: BoxFit.cover,
                          ),
                        ),
                      ),
            ),
          ),
          if (topThreeCards)
            PositionedDirectional(
              bottom: 0,
              start: 0,
              child: Container(
                decoration: BoxDecoration(
                  color: ColorManager.primary,
                  borderRadius: BorderRadiusDirectional.only(
                    topEnd: 8.radiusCircular,
                    bottomStart: 8.radiusCircular,
                  ),
                ),
                child: Padding(
                  padding: context.paddingSymmetric(horizontal: 5, vertical: 3),
                  child: TextWidget(
                    label,
                    style: context.bodyMedium
                        .colorExt(AppRole.onAccent)
                        .size(10),
                  ),
                ),
              ),
            ),
          if (isLarge && topThreeCards)
            PositionedDirectional(
              top: 0,
              end: 0,
              child: Container(
                height: 30.h,
                width: 10.w,
                decoration: BoxDecoration(
                  color: AppRole.accent,
                  borderRadius: BorderRadiusDirectional.only(
                    topEnd: 8.radiusCircular,
                    bottomStart: 8.radiusCircular,
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
