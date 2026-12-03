import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/gift/gift_look.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';
import 'package:general/src/features/gift/data/gift_data.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/domain/gift_lucky_port.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/gift/presentation/gift.dart';
import 'package:general/src/features/gift/presentation/view/widgets/search_textfield.dart';

class GiftScreen extends StatefulWidget {
  final MyDataModel myDataModel;
  final bool isSingleUser;
  final String? userId;
  final String? userImage;
  final String? userName;

  /// Where this sheet sends to — the place, the place, a moment. The
  /// sheet itself stays place-independent; everything that differs is here.
  final GiftTransport transport;

  const GiftScreen({
    required this.myDataModel,
    required this.isSingleUser,
    required this.userId,
    required this.userImage,
    required this.userName,
    required this.transport,
    super.key,
  });

  static GiftsEntity? chosenGift;

  @override
  State<GiftScreen> createState() => _GiftScreenState();
}

class _GiftScreenState extends State<GiftScreen> with TickerProviderStateMixin {
  late TabController? giftController;

  @override
  void initState() {
    super.initState();
    if (!di<FetchGiftBloc>().state.reqStateGiftCategory.isLoaded) {
      di<FetchGiftBloc>().add(const FetchGiftCategoryEvent());
    }
    GiftBottomBar.numberOfGift.value = 1;

    if (widget.transport.hasFixedRecipient) {
      GiftUser.userSelected.value.clear();
      GiftUserOnly.userSelected = widget.userId ?? "";
      GiftUser.userSelected.value.putIfAbsent(
        0,
        () => SelectedObject(
          userId: widget.userId ?? "",
          selected: true,
          name: widget.userName ?? "",
        ),
      );
    }

    GiftBottomBar.giftType = TypeGift.normal;
    GiftScreen.chosenGift = null;

    _initializeTabController();
  }

  /// Selects the first gift in the given list
  void _selectFirstGift(List<GiftsEntity> gifts, {int? categoryId}) {
    if (gifts.isNotEmpty) {
      final firstGift = gifts.first;
      GiftScreen.chosenGift = firstGift;
      di<GiftBloc>().add(
        ChangeGiftDataEvent(
          numOfGift: 0,
          giftId: firstGift.id,
          giftPrice: firstGift.price,
          categoryId: categoryId,
        ),
      );
    }
  }

  void _initializeTabController() {
    final state = di<FetchGiftBloc>().state;

    final filteredCategories = state.giftCategory.where((item) {
      if (item.type == 'lucky_gift') {
        return GiftLucky.offeredOn(widget.transport);
      }
      return true;
    }).toList();

    // +1 for the leading Most Used tab. The bag is not a tab: every look
    // reaches it from the briefcase icon.
    final tabLength = filteredCategories.length + 1;

    giftController = TabController(length: tabLength, vsync: this);

    giftController?.addListener(
      () {
        final controllerIndex = giftController?.index ?? 0;
        final state = di<FetchGiftBloc>().state;

        if (controllerIndex == 0) {
          // Most Used tab: plain sends; MostUsedGiftView owns auto-selection.
          GiftBottomBar.giftType = TypeGift.normal;
          GiftScreen.chosenGift = null;
          di<GiftBloc>().add(
            const ChangeGiftDataEvent(
                numOfGift: -1, giftId: -1, giftPrice: -1, categoryId: -1),
          );
          return;
        }
        final index = controllerIndex - 1;

        if (index < filteredCategories.length) {
          // Regular category tab
          final category = filteredCategories[index];
          final typeGift = TypeGift.fromString(category.type);
          GiftBottomBar.giftType = typeGift;
          di<FetchGiftBloc>().add(SetCategoryIdEvent(category.id));

          // Fetch gifts if not loaded
          if (state.getReqStateById(category.id) != RequestState.loaded) {
            di<FetchGiftBloc>().add(
              FetchGiftsByCategoryEvent(
                categoryId: category.id,
                typeId: category.id,
              ),
            );
          } else {
            // Auto-select first gift if already loaded
            _selectFirstGift(state.getGiftsById(category.id),
                categoryId: category.id);
          }
        }
      },
    );

    // Prefetch the first category so switching off the Most Used tab is
    // instant. No gift auto-selection here: the sheet opens on Most Used,
    // which owns its own selection (a category pick would be invisible).
    if (filteredCategories.isNotEmpty) {
      final firstCategory = filteredCategories.first;
      if (state.getReqStateById(firstCategory.id) != RequestState.loaded) {
        di<FetchGiftBloc>().add(SetCategoryIdEvent(firstCategory.id));

        di<FetchGiftBloc>().add(
          FetchGiftsByCategoryEvent(
            categoryId: firstCategory.id,
            typeId: firstCategory.id,
          ),
        );
      }
    }
  }

  @override
  void dispose() {
    if (GiftBottomBar.typeCandy.value == TypeCandy.luckyCandy) {
      GiftLucky.port?.endCombo();
    }
    GiftBottomBar.typeCandy.value = TypeCandy.non;

    GiftScreen.chosenGift = null;
    final filteredCategories =
        di<FetchGiftBloc>().state.giftCategory.where((item) {
      if (item.type == 'lucky_gift') {
        return GiftLucky.offeredOn(widget.transport);
      }
      return true;
    }).toList();
    if (filteredCategories.isNotEmpty) {
      final firstCategory = filteredCategories.first;
      di<FetchGiftBloc>().add(SetCategoryIdEvent(firstCategory.id));
    }

    GiftTabBarWithSearchState.showBagGiftNotifier.value = false;
    GiftTabBarWithSearchState.showSearchNotifier.value = false;
    di<GiftBloc>().add(
      const ChangeGiftDataEvent(
        numOfGift: -1,
        giftId: -1,
        giftPrice: -1,
        categoryId: -1,
      ),
    );
    giftController?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return LookBuilder<GiftSheetLook>(
      point: GiftSheetLook.point,
      builder: (context, chosen) {
        final look = chosen ?? GiftSheetLook.classic;
        return _OnOpen(
          refreshLevel: look.refreshesLevelOnOpen,
          child: _sheet(context, look),
        );
      },
    );
  }

  Widget _sheet(BuildContext context, GiftSheetLook look) {
    return BlocConsumer<FetchGiftBloc, FetchGiftsStates>(
      bloc: di<FetchGiftBloc>(),
      buildWhen: (previous, current) {
        return previous.reqStateGiftCategory != current.reqStateGiftCategory ||
            previous.categoryReqStates != current.categoryReqStates ||
            previous.bagReqState != current.bagReqState ||
            previous.searchReqState != current.searchReqState;
      },
      listener: (context, state) {
        // Re-initialize tab controller when categories are loaded.
        // The controller now always carries the +1 Most Used tab, so compare
        // against the expected length instead of checking for 0.
        final expectedFiltered = state.giftCategory.where((item) {
          if (item.type == 'lucky_gift') {
            return GiftLucky.offeredOn(widget.transport);
          }
          return true;
        }).length;
        final expectedLength = expectedFiltered + 1;
        if (state.reqStateGiftCategory == RequestState.loaded &&
            (giftController == null ||
                giftController!.length != expectedLength)) {
          setState(() {
            giftController?.dispose();
            _initializeTabController();
          });
        }

        // Auto-select first gift when gifts are loaded for current category.
        // Skipped while the Most Used tab (index 0) is showing — it owns
        // selection there and a category pick would be invisible.
        final currentCategoryId = state.categoryId;
        if ((giftController?.index ?? 0) != 0 &&
            currentCategoryId != null &&
            state.getReqStateById(currentCategoryId) == RequestState.loaded) {
          final gifts = state.getGiftsById(currentCategoryId);
          if (gifts.isNotEmpty && GiftScreen.chosenGift == null) {
            _selectFirstGift(gifts, categoryId: currentCategoryId);
          }
        }

        // Auto-select first bag gift when bag is loaded
        if (state.bagReqState == RequestState.loaded &&
            GiftBottomBar.giftType == TypeGift.bag &&
            GiftScreen.chosenGift == null) {
          _selectFirstGift(state.bagGifts,
              categoryId: -2); // Use -2 for bag category
        }
      },
      builder: (context, state) {
        if (state.reqStateGiftCategory == RequestState.loading) {
          return Center(child: AppLoading(color: AppRole.gold));
        }

        if (state.reqStateGiftCategory == RequestState.error) {
          return Center(
              child: Text(state.msgGiftCategory,
                  style: context.bodyMedium.colorExt(AppRole.textPrimary)));
        }

        final filteredCategories = state.giftCategory.where((item) {
          if (item.type == 'lucky_gift') {
            return GiftLucky.offeredOn(widget.transport);
          }
          return true;
        }).toList();
        final category = di<FetchGiftBloc>().state.giftCategory.firstWhere(
              (c) => c.id == di<FetchGiftBloc>().state.categoryId,
              orElse: () =>
                  const GiftCategoryModel(id: -1, title: '', type: ''),
            );

        return ValueListenableBuilder<TypeCandy>(
          valueListenable: GiftBottomBar.typeCandy,
          builder: (BuildContext context, TypeCandy type, _) {
            if (type == TypeCandy.luckyCandy) {
              return SizedBox(
                height: MediaQuery.of(context).size.height / 5,
                child: GiftBottomBar(
                  showData: false,
                  transport: widget.transport,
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
                  dialogBorderColor:
                      AppRole.gold.withValues(alpha: 0.2),
                  numberFormatPrefix: 'item',
                ),
              );
            }
            final keyboardHeight = MediaQuery.of(context).viewInsets.bottom;

            return AnimatedPadding(
              duration: const Duration(milliseconds: 250),
              padding: EdgeInsets.only(bottom: keyboardHeight),
              child: SizedBox(
                height: MediaQuery.of(context).size.height * look.heightFactor,
                width: double.infinity,
                child: look.draw(GiftSheetParts(
                  state: state,
                  filteredCategories: filteredCategories,
                  category: category,
                  giftController: giftController,
                  myDataModel: widget.myDataModel,
                  isSingleUser: widget.isSingleUser,
                  userId: widget.userId,
                  userImage: widget.userImage,
                  userName: widget.userName,
                  transport: widget.transport,
                )),
              ),
            );
          },
        );
      },
    );
  }
}

/// Asks for a fresh level of the sender when the sheet opens with a look that shows the level bar (and again when the
/// look changes to one that does, with the sheet open).
class _OnOpen extends StatefulWidget {
  const _OnOpen({required this.refreshLevel, required this.child});

  final bool refreshLevel;
  final Widget child;

  @override
  State<_OnOpen> createState() => _OnOpenState();
}

class _OnOpenState extends State<_OnOpen> {
  @override
  void initState() {
    super.initState();
    if (widget.refreshLevel) _refresh();
  }

  @override
  void didUpdateWidget(_OnOpen old) {
    super.didUpdateWidget(old);
    if (widget.refreshLevel && !old.refreshLevel) _refresh();
  }

  void _refresh() => Places.call('levels.refresh', {'what': 'mine'});

  @override
  Widget build(BuildContext context) => widget.child;
}
