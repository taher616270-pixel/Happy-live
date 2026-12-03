import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/gift/gift_user_fields.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/data/gift_data.dart';
import 'package:general/src/features/gift/domain/gift_lucky_port.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/presentation/gift.dart';
import 'package:general/src/features/gift/presentation/view/widgets/gifts_section_description_header.dart';
import 'package:general/src/features/gift/presentation/view/widgets/most_used_gift_view.dart';
import 'package:general/src/features/gift/presentation/view/widgets/search_textfield.dart';

class GiftSheetModernDesign extends StatelessWidget {
  final FetchGiftsStates state;
  final List<GiftCategoryEntity> filteredCategories;
  final GiftCategoryEntity category;
  final TabController? giftController;
  final MyDataModel myDataModel;
  final bool isSingleUser;
  final String? userId;
  final String? userImage;
  final String? userName;
  final GiftTransport transport;

  const GiftSheetModernDesign({
    required this.state,
    required this.filteredCategories,
    required this.category,
    required this.giftController,
    required this.myDataModel,
    required this.isSingleUser,
    required this.userId,
    required this.userImage,
    required this.userName,
    required this.transport,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    final Set<TypeGift> headerSupportedTypes = {
      TypeGift.lucky,
    };
    final giftType = TypeGift.fromString(category.type);

    return Column(
      mainAxisAlignment: MainAxisAlignment.end,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (headerSupportedTypes.contains(giftType) ||
            giftCategoryHeaderFor(giftType.value) != null) ...[
          GiftsSectionDescriptionHeader(
            type: TypeGift.fromString(category.type),
            backgroundColor: AppRole.coverBlack.withValues(alpha: 0.8),
            horizontalPadding: 5,
          ),
          AppSpace.xs.hBox,
        ],
        Container(
          height: MediaQuery.of(context).size.height * 0.45,
          width: double.infinity,
          decoration: BoxDecoration(
            color: AppRole.coverBlack.withValues(alpha: 0.9),
          ),
          padding: context.paddingSymmetric(horizontal: AppSpace.xs),
          child: Column(
            children: [
              if (!transport.hasFixedRecipient)
                isSingleUser
                    ? GiftUserOnly(
                        userId: userId ?? "",
                        transport: transport,
                        userImage: userImage ?? "",
                        userName: userName ?? "",
                        selectedBorderColor: AppRole.gold,
                      )
                    : GiftUser(
                        transport: transport,
                        containerHeight: 40.h,
                        useModernLayout: true,
                        selectedBorderColor: AppRole.gold,
                        labelTextColor:
                            AppRole.onDark.withValues(alpha: 0.4),
                        seatNumberBackgroundColor: AppRole.gold,
                        seatNumberTextColor: AppRole.onDark,
                        allButtonBackgroundColor: AppRole.gold,
                        allButtonTextColor: AppRole.coverBlack,
                        allButtonBorderRadius: 50,
                      ),
              // The sender's level bar: whatever fills `levels.bar` draws it from these values; nothing where it is empty.
              PlaceView(
                'levels.bar',
                args: {
                  'levelTextColor': AppRole.gold,
                  'progressBarColor': AppRole.gold,
                  'progressBackgroundColor':
                      AppRole.onDark.withValues(alpha: 0.5),
                  'descriptionTextColor':
                      AppRole.onDark.withValues(alpha: 0.5),
                  'progressBarHeight': 2.0,
                  'showDivider': true,
                  'dividerColor': AppRole.onDark.withValues(alpha: 0.15),
                },
              ),
              GiftTabBarWithSearch(
                giftController: giftController,
                selectedLabelColor: AppRole.gold,
                unselectedLabelColor: AppRole.onDark.withAlpha(150),
                labelColorWhenBagActive: AppRole.onDark.withAlpha(150),
                showSearchIcon: true,
                briefcaseIconColor: AppRole.onDark,
                tabs: [
                  Padding(
                    padding: context.paddingOnly(end: AppSpace.sm),
                    child: Text(GiftStrings.mostUsed.tr()),
                  ),
                  ...filteredCategories.map(
                    (category) => Padding(
                      padding: context.paddingOnly(end: AppSpace.sm),
                      child: Text(category.title),
                    ),
                  ),
                ],
              ),
              ValueListenableBuilder(
                valueListenable: GiftTabBarWithSearchState.showBagGiftNotifier,
                builder: (context, showBagGiftNotifier, child) {
                  return ValueListenableBuilder<bool>(
                    valueListenable:
                        GiftTabBarWithSearchState.showSearchNotifier,
                    builder: (context, showSearch, _) {
                      if (showBagGiftNotifier) {
                        return Expanded(
                          child: PageViewGiftWidget(
                            giftType: TypeGift.bag,
                            data: state.bagGifts,
                            state: state.bagReqState,
                            message: state.bagMessage,
                            userCoins:
                                myDataModel.myStore?.coins.toString() ?? '',
                            myData: myDataModel,
                            categoryId: -2,
                            gridPaddingTop: 0,
                            cardBackgroundColor: AppRole.coverBlack,
                            selectedBorderColor: AppRole.gold,
                            normalPriceColor: AppRole.onDark,
                            selectedPriceColor: AppRole.orange,
                            enableAnimation: true,
                            showDownloadProgress: true,
                            showMusicIcon: true,
                          ),
                        );
                      }
                      if (showSearch) {
                        return Expanded(
                          child: PageViewGiftWidget(
                            giftType: TypeGift.normal,
                            data: state.searchGifts,
                            state: state.searchReqState,
                            message: state.searchMessage,
                            userCoins:
                                myDataModel.myStore?.coins.toString() ?? '',
                            myData: myDataModel,
                            categoryId: -3,
                            gridPaddingTop: 0,
                            cardBackgroundColor: AppRole.coverBlack,
                            selectedBorderColor: AppRole.gold,
                            normalPriceColor: AppRole.onDark,
                            selectedPriceColor: AppRole.orange,
                            enableAnimation: true,
                            showDownloadProgress: true,
                            showMusicIcon: true,
                          ),
                        );
                      } else {
                        return Expanded(
                          child: AppTabPages(
                            controller: giftController,
                            children: [
                              MostUsedGiftView(
                                myDataModel: myDataModel,
                                includeLucky: GiftLucky.offeredOn(transport),
                                gridPaddingTop: 0,
                                cardBackgroundColor: AppRole.coverBlack,
                                selectedBorderColor: AppRole.gold,
                                normalPriceColor: AppRole.onDark,
                                selectedPriceColor: AppRole.orange,
                                enableAnimation: true,
                                showDownloadProgress: true,
                                showMusicIcon: true,
                              ),
                              ...filteredCategories.map((category) {
                                final typeGift =
                                    TypeGift.fromString(category.type);
                                return PageViewGiftWidget(
                                  giftType: typeGift,
                                  data: state.getGiftsById(category.id),
                                  state: state.getReqStateById(category.id),
                                  message: state.getMessageById(category.id),
                                  userCoins:
                                      myDataModel.myStore?.coins.toString() ??
                                          '',
                                  myData: myDataModel,
                                  categoryId: category.id,
                                  gridPaddingTop: 0,
                                  cardBackgroundColor: AppRole.coverBlack,
                                  selectedBorderColor: AppRole.gold,
                                  normalPriceColor: AppRole.onDark,
                                  selectedPriceColor: AppRole.orange,
                                  enableAnimation: true,
                                  showDownloadProgress: true,
                                  showMusicIcon: true,
                                );
                              }),
                            ],
                          ),
                        );
                      }
                    },
                  );
                },
              ),
              GiftBottomBar(
                showData: true,
                transport: transport,
                sizeFactor: 0.8,
                containerBackgroundColor: AppRole.coverBlack,
                containerTopPadding: 5.h,
                coinImageScale: 6,
                rechargeTextColor: AppRole.orange,
                showRechargeArrow: false,
                rechargeArrowColor: AppRole.orange,
                selectionColor: AppRole.gold,
                sendButtonBorderWidth: 1,
                sendButtonBorderColor: AppRole.gold,
                numberDropdownIconColor:
                    AppRole.onDark.withValues(alpha: 0.5),
                sendButtonGradientColors: [
                  AppRole.gold.withValues(alpha: 0.75),
                  AppRole.gold.withValues(alpha: 0.95),
                  AppRole.gold,
                  AppRole.gold.withValues(alpha: 0.85),
                ],
                sendButtonBorderRadius: 30,
                dialogBackgroundColor: AppRole.coverBlack,
                dialogBorderColor: ColorManager.transparent,
                numberFormatPrefix: '',
              ),
            ],
          ),
        )
      ],
    );
  }
}
