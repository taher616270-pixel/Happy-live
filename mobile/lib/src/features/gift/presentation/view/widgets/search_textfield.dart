import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/gift_assets.dart';
import 'package:general/src/features/gift/presentation/view/component/normal_gift/gift_bottom_bar.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/bloc/fetch_gift_bloc/fetch_gift_bloc.dart';
import 'package:general/src/features/gift/presentation/bloc/fetch_gift_bloc/fetch_gift_events.dart';

class GiftTabBarWithSearch extends StatefulWidget {
  final TabController? giftController;
  final List<Widget> tabs;
  final Color selectedLabelColor;
  final Color unselectedLabelColor;
  final Color labelColorWhenBagActive;
  final bool showSearchIcon;
  final Color briefcaseIconColor;

  const GiftTabBarWithSearch({
    super.key,
    required this.giftController,
    required this.tabs,
    required this.selectedLabelColor,
    required this.unselectedLabelColor,
    required this.labelColorWhenBagActive,
    required this.showSearchIcon,
    required this.briefcaseIconColor,
  });

  @override
  State<GiftTabBarWithSearch> createState() => GiftTabBarWithSearchState();
}

class GiftTabBarWithSearchState extends State<GiftTabBarWithSearch>
    with SingleTickerProviderStateMixin {
  final TextEditingController _searchController = TextEditingController();
  static ValueNotifier<bool> showSearchNotifier = ValueNotifier(false);
  static ValueNotifier<bool> showBagGiftNotifier = ValueNotifier(false);

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: showSearchNotifier,
      builder: (context, showSearch, child) {
        return Padding(
          padding: context.paddingOnly(
            start: 5,
            end: AppSpace.xs,
            bottom: AppSpace.md,
          ),
          child: Row(
            children: [
              Expanded(
                child: Stack(
                  alignment: Alignment.centerLeft,
                  children: [
                    /// TabBar
                    Opacity(
                      opacity: showSearch ? 0.0 : 1.0,
                      child: ValueListenableBuilder(
                          valueListenable: showBagGiftNotifier,
                          builder: (context, value, child) {
                            return AppTabBar(
                              //how to unselect all the tab when i tab on the bag down
                              onTap: (value) {
                                GiftTabBarWithSearchState
                                    .showBagGiftNotifier.value = false;
                                GiftTabBarWithSearchState
                                    .showSearchNotifier.value = false;
                              },
                              isScrollable: true,
                              controller: widget.giftController,
                              indicator: AppTabIndicator(
                                indicatorColor: ColorManager.transparent,
                                indicatorWidth: 0,
                                indicatorHeight: 0,
                                radius: AppRadius.full,
                              ),
                              activeStyle: context.bodyMedium.size(14).w700,
                              inactiveStyle: context.bodyMedium.size(14).w600,
                              activeColor: showBagGiftNotifier.value == true
                                  ? widget.labelColorWhenBagActive
                                  : widget.selectedLabelColor,
                              inactiveColor: widget.unselectedLabelColor,
                              tabs: widget.tabs,
                            );
                          }),
                    ),

                    /// Animated Search TextField
                    LayoutBuilder(
                      builder: (context, constraints) {
                        final maxWidth = constraints.maxWidth;

                        return AnimatedContainer(
                          duration: const Duration(milliseconds: 300),
                          width: showSearch ? maxWidth : 0,
                          child: showSearch
                              ? SizedBox(
                                  height: 30,
                                  child: AppSearchField(
                                    compact: true,
                                    controller: _searchController,
                                    autofocus: true,
                                    onChanged: (value) {
                                      di<FetchGiftBloc>()
                                          .add(SearchGiftCategoryEvent(value));
                                    },
                                    onClose: () {
                                      showBagGiftNotifier.value = false;
                                      showSearchNotifier.value =
                                          !showSearchNotifier.value;
                                    },
                                  ),
                                )
                              : null,
                        );
                      },
                    ),
                  ],
                ),
              ),
              AppSpace.xs.wBox,
              if (!showSearch)
                Text(
                  '|',
                  style: context.bodySmall.colorExt(AppRole.textPrimary),
                ),
              AppSpace.xs.wBox,
              if (!showSearch && widget.showSearchIcon)
                InkWell(
                  child: Image.asset(
                    GiftAssets.searchIcon1,
                    height: 20,
                    width: 20,
                    color: AppRole.onDark,
                  ),
                  onTap: () {
                    showBagGiftNotifier.value = false;
                    showSearchNotifier.value = !showSearchNotifier.value;
                  },
                ),
              AppSpace.xs.wBox,
              GiftBagButton(color: widget.briefcaseIconColor),
            ],
          ),
        );
      },
    );
  }
}

/// The bag of the gift sheet: an icon in every look, and a tap opens the bag gifts over the tab pages (a second tap goes back).
class GiftBagButton extends StatelessWidget {
  const GiftBagButton({required this.color, super.key});

  final Color color;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      child: Image.asset(
        GiftAssets.briefcase,
        height: 20,
        width: 20,
        color: color,
      ),
      onTap: () {
        GiftTabBarWithSearchState.showSearchNotifier.value = false;

        if (GiftTabBarWithSearchState.showBagGiftNotifier.value) {
          GiftTabBarWithSearchState.showBagGiftNotifier.value = false;
          GiftBottomBar.giftType = TypeGift.normal;
        } else {
          di<FetchGiftBloc>().add(const FetchBagGiftEvent());

          GiftBottomBar.giftType = TypeGift.bag;
          GiftTabBarWithSearchState.showBagGiftNotifier.value = true;
        }
      },
    );
  }
}
