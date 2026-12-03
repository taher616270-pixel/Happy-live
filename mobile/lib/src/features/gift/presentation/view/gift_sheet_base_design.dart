import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/gift_user_fields.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/data/gift_data.dart';
import 'package:general/src/features/gift/domain/gift_lucky_port.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/presentation/gift.dart';
import 'package:general/src/features/gift/presentation/view/widgets/most_used_gift_view.dart';
import 'package:general/src/features/gift/presentation/view/widgets/search_textfield.dart';

class GiftSheetBaseDesign extends StatelessWidget {
  final FetchGiftsStates state;
  final List<GiftCategoryEntity> filteredCategories;
  final TabController? giftController;
  final MyDataModel myDataModel;
  final bool isSingleUser;
  final String? userId;
  final String? userImage;
  final String? userName;
  final GiftTransport transport;

  const GiftSheetBaseDesign({
    required this.state,
    required this.filteredCategories,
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
    return Column(
      mainAxisAlignment: MainAxisAlignment.end,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          height: MediaQuery.of(context).size.height * 0.45,
          width: double.infinity,
          decoration: BoxDecoration(
            color: AppRole.coverBlack,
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
                        containerHeight: 45.h,
                        useModernLayout: false,
                        selectedBorderColor: AppRole.gold,
                        labelTextColor:
                            AppRole.onDark.withValues(alpha: 0.4),
                        seatNumberBackgroundColor: AppRole.gold,
                        seatNumberTextColor: AppRole.onDark,
                        allButtonBackgroundColor: AppRole.gold,
                        allButtonTextColor: AppRole.coverBlack,
                        allButtonBorderRadius: 50,
                      ),
              const SizedBox(),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: AppSpace.xs),
                child: Row(
                  children: [
                    Expanded(
                      child: AppTabBar(
                        // A tab leaves the bag view, like the bag icon does.
                        onTap: (_) {
                          GiftTabBarWithSearchState.showBagGiftNotifier.value = false;
                          GiftTabBarWithSearchState.showSearchNotifier.value = false;
                        },
                        isScrollable: true,
                        controller: giftController,
                        indicator: AppTabIndicator(
                          indicatorColor: AppRole.onDark,
                          indicatorWidth: 18.0.w,
                          indicatorHeight: AppSpace.xs.h,
                          radius: AppRadius.full,
                        ),
                        activeStyle: context.bodyMedium.colorExt(AppRole.onDark),
                        inactiveStyle: context.bodyMedium
                            .colorExt(AppRole.onDark.withValues(alpha: 0.6)),
                        labels: [
                          GiftStrings.mostUsed.tr(),
                          ...filteredCategories.map((category) => category.title),
                        ],
                      ),
                    ),
                    AppSpace.xs.wBox,
                    GiftBagButton(color: AppRole.onDark),
                  ],
                ),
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
                            categoryId: -2, // Bag category
                            gridPaddingTop: 10,
                            cardBackgroundColor: null,
                            selectedBorderColor: AppRole.gold,
                            normalPriceColor: AppRole.onDark,
                            selectedPriceColor: AppRole.orange,
                            enableAnimation: false,
                            showDownloadProgress: true,
                            showMusicIcon: false,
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
                            categoryId: -3, // Search category
                            gridPaddingTop: 10,
                            cardBackgroundColor: null,
                            selectedBorderColor: AppRole.gold,
                            normalPriceColor: AppRole.onDark,
                            selectedPriceColor: AppRole.orange,
                            enableAnimation: false,
                            showDownloadProgress: true,
                            showMusicIcon: false,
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
                                gridPaddingTop: 10,
                                cardBackgroundColor: null,
                                selectedBorderColor: AppRole.gold,
                                normalPriceColor: AppRole.onDark,
                                selectedPriceColor: AppRole.orange,
                                enableAnimation: false,
                                showDownloadProgress: true,
                                showMusicIcon: false,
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
                                  gridPaddingTop: 10,
                                  cardBackgroundColor: null,
                                  selectedBorderColor: AppRole.gold,
                                  normalPriceColor: AppRole.onDark,
                                  selectedPriceColor: AppRole.orange,
                                  enableAnimation: false,
                                  showDownloadProgress: true,
                                  showMusicIcon: false,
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
                sizeFactor: 1.0,
                containerBackgroundColor: ColorManager.transparent,
                containerTopPadding: 0,
                coinImageScale: 4,
                rechargeTextColor: AppRole.orange,
                selectionColor: AppRole.gold,
                showRechargeArrow: true,
                rechargeArrowColor: AppRole.orange,
                sendButtonBorderWidth: 1,
                sendButtonBorderColor: AppRole.gold,
                numberDropdownIconColor: AppRole.info,
                sendButtonGradientColors: const [],
                sendButtonBorderRadius: 30,
                dialogBackgroundColor: AppRole.surface,
                dialogBorderColor: AppRole.gold.withValues(alpha: 0.2),
                numberFormatPrefix: 'item',
              ),
            ],
          ),
        )
      ],
    );
  }
}
