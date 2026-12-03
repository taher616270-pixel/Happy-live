import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/widgets/nav_bar_icon.dart';
import 'package:general/src/features/room/home_looks/home_looks.dart';
import 'package:general/src/features/room/presentation/home_rooms/room_list_warm_gate.dart';

/// The id of the tab the voice rooms put on the bar.
const String roomHomeNavTabId = 'home';

/// The voice rooms' tab: the strip of the home tabs the open features
/// registered. Its name is the party in every look, new theme or old (owner, 2026-11-27); a shell look whose home is another page names it
/// itself (`LayoutShellLook.tabLabels`). The icon is the old home's until the rooms choose their own.
final NavTab roomHomeNavTab = NavTab(
  id: roomHomeNavTabId,
  order: 0,
  feature: 'voice_rooms',
  labelKey: RoomStrings.party,
  pageBuilder: (_) => const RoomsHomeLooked(),
  onEntered: () => RoomTabInFront.value.value = true,
  onLeft: () => RoomTabInFront.value.value = false,
  iconBuilder: (_, {required active}) => NavBarIcon(
    tabIndex: 0,
    isSelected: active,
    fallbackIcon: Icons.home_rounded,
    size: 28.5.h,
  ),
);
