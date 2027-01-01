import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart';

/// The colours of one VIP level's screens. The server sends them with the level (the panel edits them);
/// a level without a colour takes the kit's role colours.
class VipLevelLook {
  const VipLevelLook(this.colors);

  final VipLevelColors colors;

  /// The black under a level's picture: the scrim role at full strength, the one a full-screen picture is laid on.
  static Color get _ink => AppRole.coverBlack;

  /// The page background of the level.
  Color get background =>
      Methods.safeHexColor(colors.background) ?? Color.lerp(_ink, AppRole.accent, 0.25)!;

  /// The level's gold as a colour to fill with (the buy button's dark stop): the server's, or the accent when the level has none.
  Color get _goldFill => Methods.safeHexColor(colors.gold) ?? AppRole.accent;

  /// The gold of titles and prices, as ink. A level's page is a dark picture and its bottom bar the scrim black in the light look as well as
  /// the dark one, and the bar is the lighter of the two, so the ink has to read (4.5) on the bar: the level's gold stays as it is where
  /// it does, and where it does not (a light look's accent is dark, and so is a green one) it is the ink that does.
  Color get gold => ColorManager.readableInk(_goldFill, [AppRole.coverBlack]);

  /// Did the server send a colour for the buy button (its two stops are the level's gold)? A level with none is drawn in the look's roles.
  bool get _fillIsTheServers => Methods.safeHexColor(colors.gold) != null || Methods.safeHexColor(colors.goldLight) != null;

  /// The two stops of the buy button: the level's own gold when the server sent one, else the accent (flat: the kit's fill, whose ink is
  /// [AppRole.onAccent]; a lighter stop would not carry that ink).
  List<Color> get buttonGradient => _fillIsTheServers
      ? [
          Methods.safeHexColor(colors.goldLight) ?? Color.lerp(AppRole.accent, AppRole.onDark, 0.5)!,
          _goldFill,
        ]
      : [AppRole.accent, AppRole.accent];

  /// The ink on the buy button: [AppRole.onAccent], the kit's ink on the accent (4.5 in all 16 looks), when the button is the accent; on a
  /// level's own colours, black or white, whichever reads on both stops of its gradient (the stops are the server's colours).
  Color get buttonInk => _fillIsTheServers
      ? ColorManager.readableInk(
          ColorManager.inkOn(Color.lerp(buttonGradient.first, buttonGradient.last, 0.5)!),
          buttonGradient,
        )
      : AppRole.onAccent;
}

/// The ink of the VIP header (the back arrow, the title and the tabs): the bag tab is a page of the look in force, a level's page is dark in both looks.
Color vipHeaderInk(int tab) => tab == 0 ? AppRole.textPrimary : AppRole.onDark;
