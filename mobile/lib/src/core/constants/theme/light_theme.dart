import 'package:general/src/core/index.dart';

class LightTheme {
  /// Built fresh on each access so it reflects the CURRENT palette (a runtime
  /// palette switch must land in the same session). A `static final` froze the
  /// ThemeData at first access.
  ///
  /// Every branch below asks the PALETTE whether its pages are dark
  /// ([AppPalette.isDark]) — never which theme is running. A theme
  /// and a palette are independent, so the same screens render correctly in a
  /// light or a dark palette without this file knowing either.
  static ThemeData get theme {
    final p = ColorManager.palette;
    final isDark = p.isDark;
    return ThemeData(
      fontFamily: "AppFont",
      // A dark palette keeps Material's own defaults (dividers, icons,
      // overlays) inside the dark shade for every widget that reads the theme.
      brightness: isDark ? Brightness.dark : Brightness.light,
      colorScheme: isDark
          ? ColorScheme.dark(
              primary: p.primary,
              secondary: p.accentSecondary ?? p.primary,
              surface: p.surface,
              onSurface: p.textPrimary,
            )
          : ColorScheme.light(
              primary: p.primary,
              secondary: p.accentSecondary ?? p.primary,
            ),
      // The app-wide default scaffold fill, so every screen that doesn't set an
      // explicit background still matches the palette. See
      // [AppPalette.materialScaffold] for why this is its own role and not
      // [AppPalette.backgroundAlt].
      scaffoldBackgroundColor: p.materialScaffold,
      // Cursor, selection and the drop handle are the accent role, not Material's purple.
      textSelectionTheme: TextSelectionThemeData(
        cursorColor: AppRole.focusRing,
        selectionColor: AppRole.accent.withValues(alpha: 0.3),
        selectionHandleColor: AppRole.focusRing,
      ),
      // A Material TextButton (the actions of a dialog) is the accent as text where it reads, and deeper where it does not: a yellow or a pastel one
      // is 1.4:1 on a white card.
      textButtonTheme: AppButton.textActionsTheme,
      // Dark: the dark page with its text ink. Light: the buyer's header colour or the surface, with the ink that
      // reads on it. It used to be black with no ink, so a bare AppBar showed dark text on black.
      appBarTheme: AppBarTheme(
        backgroundColor: isDark ? p.background : (p.headerBg ?? p.surface),
        surfaceTintColor: ColorManager.transparent,
        foregroundColor: isDark ? p.textPrimary : ColorManager.inkOn(p.headerBg ?? p.surface),
        iconTheme: IconThemeData(color: isDark ? p.textPrimary : ColorManager.inkOn(p.headerBg ?? p.surface)),
      ),
      bottomNavigationBarTheme: BottomNavigationBarThemeData(
        backgroundColor: ColorManager.bottomNavColor,
      ),
      // Dialogs / sheets / cards / menus: a dark palette paints its elevated
      // surface so every showDialog/showModalBottomSheet that relies on theme
      // defaults lands in the shade automatically.
      dialogTheme: isDark
          ? DialogThemeData(
              backgroundColor: p.surface,
              surfaceTintColor: ColorManager.transparent,
              shape: RoundedRectangleBorder(borderRadius: 20.radius),
            )
          : null,
      bottomSheetTheme: isDark
          ? BottomSheetThemeData(
              backgroundColor: p.surface,
              surfaceTintColor: ColorManager.transparent,
              modalBackgroundColor: p.surface,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.only(
                  topLeft: 20.radiusCircular,
                  topRight: 20.radiusCircular,
                ),
              ),
            )
          : null,
      cardTheme: isDark
          ? CardThemeData(
              color: p.surface,
              surfaceTintColor: ColorManager.transparent,
              shape: RoundedRectangleBorder(borderRadius: 16.radius),
            )
          : null,
      popupMenuTheme: isDark
          ? PopupMenuThemeData(
              color: p.surfaceAlt,
              surfaceTintColor: ColorManager.transparent,
              textStyle: TextStyle(
                color: p.textPrimary,
                fontFamily: 'AppFont',
                fontSize: 14.sp,
              ),
            )
          : null,
      snackBarTheme: isDark
          ? SnackBarThemeData(
              backgroundColor: p.surfaceAlt,
              contentTextStyle: TextStyle(
                color: p.textPrimary,
                fontFamily: 'AppFont',
                fontSize: 14.sp,
              ),
            )
          : null,
      tabBarTheme: isDark
          ? TabBarThemeData(
              labelColor: p.textPrimary,
              unselectedLabelColor: p.textSecondary,
              indicatorColor: p.accentSecondary ?? p.primary,
            )
          : null,
      iconTheme: isDark ? IconThemeData(color: p.textPrimary) : null,
      listTileTheme: isDark
          ? ListTileThemeData(
              textColor: p.textPrimary,
              iconColor: p.textSecondary,
            )
          : null,
      textTheme: TextTheme(
        displayMedium: TextStyle(
          fontSize: 28.sp,
          fontWeight: FontWeight.w700,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        headlineMedium: TextStyle(
          fontSize: 22.sp,
          fontWeight: FontWeight.w700,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        titleMedium: TextStyle(
          fontSize: 18.sp,
          fontWeight: FontWeight.w600,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        labelLarge: TextStyle(
          fontSize: 16.sp,
          fontWeight: FontWeight.w600,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        labelMedium: TextStyle(
          fontSize: 13.sp,
          fontWeight: FontWeight.w600,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        labelSmall: TextStyle(
          fontSize: 12.sp,
          fontWeight: FontWeight.w500,
          color: ColorManager.secondaryText,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        titleLarge: TextStyle(
          fontSize: 20.sp,
          fontWeight: FontWeight.w600,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        bodyLarge: TextStyle(
          fontSize: 16.sp,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        bodyMedium: TextStyle(
          fontSize: 14.sp,
          color: ColorManager.textPrimary,
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
        bodySmall: TextStyle(
          fontSize: 12.sp,
          color: ColorManager.textPrimary.withValues(alpha: 0.60),
          fontFamily: 'AppFont',
          fontFamilyFallback: const ['sans-serif'],
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        // The palette's own field fill, so [AppPalette.textPrimary] stays
        // readable on it whichever palette is in force.
        fillColor: p.fieldFill,
        hintStyle: isDark
            ? TextStyle(
                color: p.textSecondary,
                fontFamily: 'AppFont',
                fontSize: 14.sp,
              )
            : null,
        // The panel's `field` and `card` roles are both white in the light look, so a field with a transparent
        // edge has none at all on a card, a dialog or a sheet (white on white). The idle edge is the `border_strong`
        // role, the one the kit's own field draws: 3:1 on what it sits on, as the edge of a control must be. The
        // quiet `border` hairline is what a field that is off keeps (it is exempt from the contrast). A focused field
        // shows the focus ring, the accent made to read 3:1 when the buyer's colour is pale.
        enabledBorder: OutlineInputBorder(
          borderRadius: 30.radius,
          borderSide: BorderSide(
            width: 1.5,
            color: AppRole.borderStrong,
          ),
        ),
        border: OutlineInputBorder(
          borderRadius: 30.radius,
          borderSide: BorderSide(
            width: 1.5,
            color: AppRole.border,
          ),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: 30.radius,
          borderSide: BorderSide(
            width: 1.5,
            color: AppRole.focusRing,
          ),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: 30.radius,
          borderSide: BorderSide(
            color: AppRole.danger,
            width: 1.5,
          ),
        ),
      ),
      dividerTheme: DividerThemeData(
        color: p.divider,
        thickness: 1.0,
      ),
      checkboxTheme: CheckboxThemeData(
        side: WidgetStateBorderSide.resolveWith(
          (s) => s.contains(WidgetState.selected) ? BorderSide(color: AppRole.primaryEdge, width: 1.5) : BorderSide.none,
        ),
        fillColor: WidgetStateProperty.resolveWith(
          (s) => s.contains(WidgetState.selected) ? AppRole.checkbox : Colors.transparent,
        ),
        checkColor: WidgetStatePropertyAll(
          AppRole.checkboxCheck,
        ),
        shape: RoundedRectangleBorder(
          side: BorderSide.none,
          borderRadius: 10.5.radius,
        ),
      ),
      pageTransitionsTheme: const PageTransitionsTheme(
        builders: {
          TargetPlatform.android: FadeUpwardsPageTransitionsBuilder(),
          TargetPlatform.iOS: FadeUpwardsPageTransitionsBuilder(),
        },
      ),
      );
  }
}
