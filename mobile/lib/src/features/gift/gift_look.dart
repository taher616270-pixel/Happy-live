import 'package:flutter/material.dart' show TabController;
import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart' show MyDataModel;
import 'package:general/src/features/gift/data/gift_data.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/gift_assets.dart';
import 'package:general/src/features/gift/gift_sheet_colors.dart';
import 'package:general/src/features/gift/presentation/bloc/fetch_gift_bloc/fetch_gift_states.dart';
import 'package:general/src/features/gift/presentation/view/gift_sheet_base_design.dart';
import 'package:general/src/features/gift/presentation/view/gift_sheet_mico_design.dart';
import 'package:general/src/features/gift/presentation/view/gift_sheet_modern_design.dart';

/// What a sheet look draws a sheet from: the catalogue state, the tab controller and where the gift goes.
@immutable
class GiftSheetParts {
  const GiftSheetParts({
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
  });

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
}

/// One way of drawing the gift sheet (page `gifts.sheet`): the registered value of a look.
@immutable
class GiftSheetLook {
  const GiftSheetLook({required this.draw, required this.refreshesLevelOnOpen, this.heightFactor = 0.6});

  /// The page the server declares in `slots.theme_looks` of gifts.
  static const point = 'gifts.sheet';
  static const classicId = 'classic';
  static const modernId = 'modern';
  static const micoId = 'mico';
  static const nuoId = 'nuo';
  static const zujajiId = 'zujaji';
  static const snapyId = 'snapy';

  final Widget Function(GiftSheetParts parts) draw;

  /// The sheet shows the sender's level bar, so it asks for a fresh level when it opens.
  final bool refreshesLevelOnOpen;

  /// The share of the screen the sheet takes (the screen behind stays visible above it).
  final double heightFactor;

  static final GiftSheetLook classic = GiftSheetLook(
    refreshesLevelOnOpen: false,
    draw: (p) => GiftSheetBaseDesign(
      state: p.state,
      filteredCategories: p.filteredCategories,
      giftController: p.giftController,
      myDataModel: p.myDataModel,
      isSingleUser: p.isSingleUser,
      userId: p.userId,
      userImage: p.userImage,
      userName: p.userName,
      transport: p.transport,
    ),
  );

  static final GiftSheetLook modern = GiftSheetLook(
    refreshesLevelOnOpen: true,
    draw: (p) => GiftSheetModernDesign(
      state: p.state,
      filteredCategories: p.filteredCategories,
      category: p.category,
      giftController: p.giftController,
      myDataModel: p.myDataModel,
      isSingleUser: p.isSingleUser,
      userId: p.userId,
      userImage: p.userImage,
      userName: p.userName,
      transport: p.transport,
    ),
  );

  /// The mico theme's sheet: its own surface, recipients, tabs, four column grid and send bar, at 52% of the screen.
  static final GiftSheetLook mico = GiftSheetLook(
    refreshesLevelOnOpen: false,
    heightFactor: giftMicoHeightFactor,
    draw: (p) => GiftSheetMicoDesign(
      state: p.state,
      filteredCategories: p.filteredCategories,
      giftController: p.giftController,
      myDataModel: p.myDataModel,
      isSingleUser: p.isSingleUser,
      userId: p.userId,
      userImage: p.userImage,
      userName: p.userName,
      transport: p.transport,
    ),
  );

  /// The Nuo theme's sheet (Naddy Star): the mico sheet's layout (one dark surface, recipients, tabs, four columns, send bar) in the colours of the Nuo palette: gold capsules, the chosen gift framed in gold, a gold send button.
  static final GiftSheetLook nuo = GiftSheetLook(
    refreshesLevelOnOpen: false,
    heightFactor: giftMicoHeightFactor,
    draw: (p) => GiftSheetMicoDesign(
      colors: GiftSheetColors.nuo,
      state: p.state,
      filteredCategories: p.filteredCategories,
      giftController: p.giftController,
      myDataModel: p.myDataModel,
      isSingleUser: p.isSingleUser,
      userId: p.userId,
      userImage: p.userImage,
      userName: p.userName,
      transport: p.transport,
    ),
  );

  /// The Zujaji theme's sheet: the mico sheet's layout in the colours of the Zujaji palette (the floating card of the design file 3b is not drawn yet: the sheet takes the bottom like the others).
  static final GiftSheetLook zujaji = GiftSheetLook(
    refreshesLevelOnOpen: false,
    heightFactor: giftMicoHeightFactor,
    draw: (p) => GiftSheetMicoDesign(
      colors: GiftSheetColors.zujaji,
      state: p.state,
      filteredCategories: p.filteredCategories,
      giftController: p.giftController,
      myDataModel: p.myDataModel,
      isSingleUser: p.isSingleUser,
      userId: p.userId,
      userImage: p.userImage,
      userName: p.userName,
      transport: p.transport,
    ),
  );

  /// The Snapy theme's sheet: the mico sheet's layout in the colours of the Snapy palette (no reference of the Snapy sheet exists; by the owner's decision it is made like the others).
  static final GiftSheetLook snapy = GiftSheetLook(
    refreshesLevelOnOpen: false,
    heightFactor: giftMicoHeightFactor,
    draw: (p) => GiftSheetMicoDesign(
      colors: GiftSheetColors.snapy,
      state: p.state,
      filteredCategories: p.filteredCategories,
      giftController: p.giftController,
      myDataModel: p.myDataModel,
      isSingleUser: p.isSingleUser,
      userId: p.userId,
      userImage: p.userImage,
      userName: p.userName,
      transport: p.transport,
    ),
  );

  /// The chosen look, or the classic one when none is chosen. Read where the widget builds.
  static GiftSheetLook of() => Look.of<GiftSheetLook>(point) ?? classic;
}

/// One way of drawing the gift button (page `gifts.button`): the icon and the box it is drawn in.
@immutable
class GiftButtonLook {
  const GiftButtonLook({required this.asset, required this.size, required this.fit});

  static const point = 'gifts.button';
  static const classicId = 'classic';
  static const pictureIconsId = 'picture_icons';

  final String asset;

  /// Side of the square the icon is drawn in, before ScreenUtil scaling.
  final double size;
  final BoxFit fit;

  static final GiftButtonLook classic = GiftButtonLook(asset: GiftAssets.giftButton, size: 35, fit: BoxFit.contain);
  static final GiftButtonLook pictureIcons = GiftButtonLook(asset: GiftAssets.giftIconNew, size: 50, fit: BoxFit.cover);
}

/// Top-level so a container rebuild registers the very same objects again.
final List<LookRegistration> giftLooks = <LookRegistration>[
  LookRegistration<GiftSheetLook>(point: GiftSheetLook.point, look: GiftSheetLook.classicId, value: GiftSheetLook.classic),
  LookRegistration<GiftSheetLook>(point: GiftSheetLook.point, look: GiftSheetLook.modernId, value: GiftSheetLook.modern),
  LookRegistration<GiftSheetLook>(point: GiftSheetLook.point, look: GiftSheetLook.micoId, value: GiftSheetLook.mico),
  LookRegistration<GiftSheetLook>(point: GiftSheetLook.point, look: GiftSheetLook.nuoId, value: GiftSheetLook.nuo),
  LookRegistration<GiftSheetLook>(point: GiftSheetLook.point, look: GiftSheetLook.zujajiId, value: GiftSheetLook.zujaji),
  LookRegistration<GiftSheetLook>(point: GiftSheetLook.point, look: GiftSheetLook.snapyId, value: GiftSheetLook.snapy),
  LookRegistration<GiftButtonLook>(point: GiftButtonLook.point, look: GiftButtonLook.classicId, value: GiftButtonLook.classic),
  LookRegistration<GiftButtonLook>(point: GiftButtonLook.point, look: GiftButtonLook.pictureIconsId, value: GiftButtonLook.pictureIcons),
];
