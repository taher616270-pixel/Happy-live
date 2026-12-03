import 'dart:ui';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/ui/app_scene.dart';

/// The id the server declares for [sheetScenePoint] besides `classic`.
const String sheetSceneMico = 'mico';
const String sheetSceneAsri = 'asri';

/// The mico look of the sheets opened over a room or a broadcast (khaled's spec of the real Mico, `mico-kit-1123/SPEC.md` 1.3): black at 98%, 12 dp top corners, a
/// clear barrier (the room behind is not darkened), no handle, no title bar (the content brings its own section title). One of the theme's fixed colours
/// (owner decision 2026-11-23: the mico theme has fixed colours), counted in the themes ceiling of `fixed_colors_by_folder_test`.
const SheetSceneSpec micoSheetScene = SheetSceneSpec(
  surface: Color(0xFA020101),
  radius: 12,
  barrier: Color(0x00000000),
  handle: false,
  header: false,
);

/// The asri look of the sheets over a room (khaled, `themes-distinct-1124/ROOMS.md` 2.4, approved): a near-black purple surface (`15141C`, not the base's navy) and 20 dp top
/// corners; the handle, the title bar and the barrier are the base's. A fixed colour of the theme (counted in the themes ceiling).
const SheetSceneSpec asriSheetScene = SheetSceneSpec(surface: Color(0xFF15141C), radius: 20);

/// Puts the sheet looks of the themes feature into the base's look registry. Idempotent: a logout re-registers the modules.
void registerSheetSceneLooks() {
  lookRegistry
    ..register(const LookRegistration<SheetSceneSpec>(point: sheetScenePoint, look: sheetSceneMico, value: micoSheetScene))
    ..register(const LookRegistration<SheetSceneSpec>(point: sheetScenePoint, look: sheetSceneAsri, value: asriSheetScene));
}
