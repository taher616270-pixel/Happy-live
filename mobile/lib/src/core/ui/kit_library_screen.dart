import 'package:general/src/core/index.dart';

/// The UI kit library: every element of the kit drawn once, with a light/dark switch and an
/// Arabic/English switch at the top so each one can be checked in all four combinations.
/// Elements are added here as they join the kit.
class KitLibraryScreen extends StatefulWidget {
  const KitLibraryScreen({super.key, this.extraSections = const []});

  /// Sections other kit parts add under the built-in ones.
  final List<Widget> extraSections;

  @override
  State<KitLibraryScreen> createState() => _KitLibraryScreenState();
}

class _KitLibraryScreenState extends State<KitLibraryScreen> {
  String? _choice;
  DateTime? _date;
  final _field = TextEditingController();
  final _password = TextEditingController();
  bool _switch = true;
  bool _check = true;
  int _radio = 0;

  @override
  void dispose() {
    _field.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _theme(ThemeChoice choice) async {
    await AppThemeMode.setChoice(choice);
    if (mounted) setState(() {});
  }

  Future<void> _language(String code) async {
    await AppLanguage.change(context, code);
    if (mounted) setState(() {});
  }

  Widget _title(String text) => Padding(
        padding: EdgeInsetsDirectional.only(
          top: AppSpace.xl.h,
          bottom: AppSpace.sm.h,
        ),
        child: Text(
          text,
          style: context.bodyMedium.size(16).w700.colorExt(AppRole.textPrimary),
        ),
      );

  Widget _gap() => SizedBox(height: AppSpace.md.h);

  Widget _controls() {
    final dark = AppThemeMode.isDark;
    final ar = context.locale.languageCode == 'ar';
    return Row(
      children: [
        Expanded(
          child: AppButton(
            label: dark ? StringManager.lightMode.tr() : StringManager.darkMode.tr(),
            variant: AppButtonVariant.secondary,
            size: AppButtonSize.sm,
            onPressed: () => _theme(dark ? ThemeChoice.light : ThemeChoice.dark),
          ),
        ),
        SizedBox(width: AppSpace.md.w),
        Expanded(
          child: AppButton(
            label: ar ? 'English' : 'العربية',
            variant: AppButtonVariant.secondary,
            size: AppButtonSize.sm,
            onPressed: () => _language(ar ? 'en' : 'ar'),
          ),
        ),
      ],
    );
  }

  List<Widget> _buttons() {
    final label = StringManager.confirm.tr();
    return [
      AppButton(label: label, onPressed: () {}),
      _gap(),
      AppButton(
          label: label, variant: AppButtonVariant.secondary, onPressed: () {}),
      _gap(),
      AppButton(
          label: label, variant: AppButtonVariant.ghost, onPressed: () {}),
      _gap(),
      AppButton(
          label: StringManager.deleteAccount.tr(),
          variant: AppButtonVariant.danger,
          onPressed: () {}),
      _gap(),
      AppButton(label: label, isLoading: true, onPressed: () {}),
      _gap(),
      AppButton(label: label, onPressed: null),
      _gap(),
      Row(
        children: [
          AppIconButton(
            icon: Icons.search,
            semanticLabel: StringManager.search.tr(),
            onPressed: () {},
          ),
          AppIconButton(
            icon: Icons.settings_outlined,
            semanticLabel: StringManager.settings.tr(),
            variant: AppButtonVariant.secondary,
            onPressed: () {},
          ),
          AppIconButton(
            icon: Icons.notifications_outlined,
            semanticLabel: StringManager.notificationSettings.tr(),
            variant: AppButtonVariant.primary,
            onPressed: () {},
          ),
          AppIconButton(
            icon: Icons.search,
            semanticLabel: StringManager.search.tr(),
            onPressed: null,
          ),
        ],
      ),
    ];
  }

  List<Widget> _fields() => [
        AppSearchField(controller: _field),
        _gap(),
        const AppSearchField(compact: true),
        _gap(),
        AppTextField.pin(),
        _gap(),
        AppTextField(
          controller: _password,
          label: StringManager.password.tr(),
          hint: StringManager.password.tr(),
          isPassword: true,
        ),
        _gap(),
        AppTextField(
          label: StringManager.kitSampleName.tr(),
          errorText: StringManager.kitSampleError.tr(),
        ),
        _gap(),
        AppTextField(
          label: StringManager.kitSampleName.tr(),
          enabled: false,
        ),
      ];

  List<Widget> _rows() => [
        Center(
          child: AppPhotoEditor(
            semanticLabel: StringManager.kitSampleTitle.tr(),
            onTap: () {},
            child: ColoredBox(
              color: AppRole.border,
              child: Icon(Icons.person, size: 48.w, color: AppRole.textSecondary),
            ),
          ),
        ),
        _gap(),
        AppCoverEditor(
          label: StringManager.kitSampleTitle.tr(),
          onTap: () => showAppOptionsSheet(
            context,
            options: [
              AppSheetOption(
                icon: Icons.photo_camera_outlined,
                label: StringManager.takePhoto.tr(),
                onTap: () {},
              ),
              AppSheetOption(
                icon: Icons.photo_library_outlined,
                label: StringManager.selectFromAlbum.tr(),
                onTap: () {},
              ),
            ],
          ),
        ),
        _gap(),
        AppSection(
          children: [
            AppListRow(
              title: StringManager.kitSampleTitle.tr(),
              value: StringManager.kitSampleName.tr(),
              onTap: () {},
            ),
            AppListRow(
              title: StringManager.kitSampleTitle.tr(),
              value: StringManager.kitSampleBody.tr(),
              onTap: () {},
            ),
          ],
        ),
        _gap(),
        AppProfileHeader(
          name: StringManager.kitSampleName.tr(),
          id: Text(
            '1234567',
            style: context.bodyMedium
                .size(13)
                .w400
                .colorExt(AppRole.textSecondary),
          ),
          trailing: AppIconButton(
            icon: Icons.edit_outlined,
            semanticLabel: StringManager.kitSampleName.tr(),
            onPressed: () {},
          ),
        ),
        _gap(),
        Wrap(
          spacing: AppSpace.sm.w,
          runSpacing: AppSpace.sm.h,
          children: [
            const AppChip(label: '1234567', icon: Icons.tag),
            const AppChip(label: '1234567', tone: AppChipTone.accent),
            Container(
              color: AppRole.textPrimary,
              padding: EdgeInsets.all(AppSpace.sm.w),
              child: const AppChip(label: '1234567', tone: AppChipTone.onCover),
            ),
          ],
        ),
        _gap(),
        AppActionBar(children: [
          AppButton(label: StringManager.kitSampleTitle, onPressed: () {}),
          AppButton(label: StringManager.kitSampleName, onPressed: () {}, variant: AppButtonVariant.secondary),
        ]),
        _gap(),
        AppSection(
          title: StringManager.settings.tr(),
          children: [
            AppListRow(
              icon: Icons.language,
              title: StringManager.kitSampleTitle.tr(),
              subtitle: StringManager.kitSampleBody.tr(),
              onTap: () {},
            ),
            AppListRow(
              icon: Icons.palette_outlined,
              title: StringManager.kitSampleTitle.tr(),
              trailing: Text(
                StringManager.kitSampleName.tr(),
                style: context.bodyMedium
                    .size(13)
                    .colorExt(AppRole.textSecondary),
              ),
              onTap: () {},
            ),
            AppListRow(
              icon: Icons.notifications_outlined,
              title: StringManager.kitSampleTitle.tr(),
              switchValue: _switch,
              onSwitch: (v) => setState(() => _switch = v),
            ),
            AppListRow(
              icon: Icons.logout,
              title: StringManager.logOut.tr(),
              danger: true,
              onTap: () {},
            ),
          ],
        ),
        _gap(),
        AppCard(
          child: AppUserRow(
            name: StringManager.kitSampleName.tr(),
            id: Text(
              '1234567',
              style: context.bodyMedium
                  .size(12)
                  .colorExt(AppRole.textSecondary),
            ),
            trailing: AppButton(
              label: StringManager.confirm.tr(),
              size: AppButtonSize.sm,
              expand: false,
              onPressed: () {},
            ),
            onTap: () {},
          ),
        ),
        _gap(),
        AppCard(
          padding: EdgeInsetsDirectional.all(AppSpace.lg.w),
          child: Text(
            StringManager.kitSampleBody.tr(),
            style: context.bodyMedium.size(14).colorExt(AppRole.textPrimary),
          ),
        ),
      ];

  List<Widget> _choices() => [
        AppCard(
          child: Column(
            children: [
              for (var i = 0; i < 3; i++)
                AppRadioRow(
                  label: StringManager.kitSampleTitle.tr(),
                  selected: _radio == i,
                  onTap: () => setState(() => _radio = i),
                ),
            ],
          ),
        ),
        _gap(),
        AppCheckbox(
          value: _check,
          label: StringManager.kitSampleBody.tr(),
          onChanged: (v) => setState(() => _check = v),
        ),
        _gap(),
        DefaultTabController(
          length: 3,
          child: AppTabBar(labels: [
            for (var i = 0; i < 3; i++) StringManager.kitSampleTitle.tr(),
          ]),
        ),
        _gap(),
        DefaultTabController(
          length: 3,
          child: AppTabBar(
            kind: AppTabKind.pill,
            labels: [
              for (var i = 0; i < 3; i++) StringManager.kitSampleTitle.tr(),
            ],
          ),
        ),
        _gap(),
        DefaultTabController(
          length: 3,
          child: Container(
            color: AppRole.fixedDarkBg,
            child: AppTabBar(
              kind: AppTabKind.onPicture,
              labels: [
                for (var i = 0; i < 3; i++) StringManager.kitSampleTitle.tr(),
              ],
            ),
          ),
        ),
        _gap(),
        DefaultTabController(
          length: 3,
          child: Container(
            color: AppRole.fixedDarkBg,
            padding: EdgeInsets.all(AppSpace.sm.r),
            child: Column(
              children: [
                AppTabBar(
                  kind: AppTabKind.onPicturePill,
                  labels: [
                    for (var i = 0; i < 3; i++) StringManager.kitSampleTitle.tr(),
                  ],
                ),
                AppSpace.sm.hBox,
                Row(
                  children: [
                    const AppSkeleton.circle(onPicture: true),
                    AppSpace.md.wBox,
                    const Expanded(child: AppSkeleton(height: 16, onPicture: true)),
                  ],
                ),
              ],
            ),
          ),
        ),
        _gap(),
        DefaultTabController(
          length: 3,
          child: AppHeaderTabBar(
            tabs: [
              for (var i = 0; i < 3; i++)
                AppHeaderTab(
                  label: StringManager.kitSampleTitle.tr(),
                  tag: i == 1 ? StringManager.kitSampleBody.tr() : null,
                ),
            ],
          ),
        ),
        _gap(),
        const AppDivider(),
      ];

  List<Widget> _feedback() => [
        Row(
          children: [
            const AppProgress.circular(value: 0.64, showPercent: true),
            SizedBox(width: AppSpace.lg.w),
            const Expanded(child: AppProgress.linear(value: 0.64)),
          ],
        ),
        _gap(),
        AppButton(
          label: StringManager.kitShowToast.tr(),
          variant: AppButtonVariant.secondary,
          onPressed: () => AppToast.success(
              context, StringManager.kitSampleBody.tr()),
        ),
        _gap(),
        AppButton(
          label: StringManager.kitShowToast.tr(),
          variant: AppButtonVariant.secondary,
          onPressed: () =>
              AppToast.error(context, StringManager.kitSampleError.tr()),
        ),
        _gap(),
        AppButton(
          label: StringManager.kitShowDialog.tr(),
          variant: AppButtonVariant.secondary,
          onPressed: () => AppConfirmDialog.show(
            context,
            title: StringManager.kitSampleTitle.tr(),
            body: StringManager.kitSampleBody.tr(),
          ),
        ),
        _gap(),
        AppButton(
          label: StringManager.kitShowConfirm.tr(),
          variant: AppButtonVariant.secondary,
          onPressed: () => AppConfirmDialog.show(
            context,
            title: StringManager.kitSampleTitle.tr(),
            body: StringManager.kitSampleBody.tr(),
            danger: true,
          ),
        ),
        _gap(),
        AppButton(
          label: StringManager.kitShowSheet.tr(),
          variant: AppButtonVariant.secondary,
          onPressed: () => showAppBottomSheet<void>(
            context,
            title: StringManager.kitSampleTitle.tr(),
            child: Padding(
              padding: EdgeInsets.all(AppSpace.lg.w),
              child: TextWidget(StringManager.kitSampleBody.tr()),
            ),
          ),
        ),
      ];

  List<Widget> _states() => [
        SizedBox(height: 120.h, child: const AppLoading()),
        SizedBox(
          height: 220.h,
          child: const AppEmptyState(
            title: StringManager.homeEmptyTitle,
          ),
        ),
        SizedBox(
          height: 220.h,
          child: AppErrorView(iconSize: 56, onRetry: () {}),
        ),
        SizedBox(
          height: 220.h,
          child: AppErrorView(iconSize: 56, offline: true, onRetry: () {}),
        ),
        SizedBox(
          height: 220.h,
          child: const AppEmptyState(
            circled: true,
            icon: Icons.search_rounded,
            title: StringManager.homeEmptyTitle,
            message: StringManager.homeEmptySubtitle,
          ),
        ),
        _gap(),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: AppDashedBox(
            width: 80.w,
            height: 80.h,
            child: const Icon(Icons.add_photo_alternate_outlined),
          ),
        ),
        _gap(),
        AppSelectField<String>(
          label: StringManager.kitSampleName.tr(),
          hint: StringManager.kitSampleTitle.tr(),
          value: _choice,
          options: const [
            AppSelectOption(value: 'a', label: StringManager.kitSampleTitle),
            AppSelectOption(value: 'b', label: StringManager.kitSampleName),
          ],
          onChanged: (v) => setState(() => _choice = v),
        ),
        _gap(),
        AppSelectField<DateTime>.date(
          label: StringManager.kitSampleName.tr(),
          value: _date,
          onChanged: (v) => setState(() => _date = v),
          max: DateTime.now(),
        ),
        _gap(),
        Row(
          children: [
            const AppFeatureIcon(iconKey: 'base.kit.sample', fallbackAsset: 'assets/images/app_icon.png', size: 32),
            AppSpace.md.wBox,
            const AppFeatureIcon(iconKey: 'base.kit.sample_mono', fallbackAsset: 'assets/images/app_icon.png', tint: true, size: 32),
          ],
        ),
        _gap(),
        Row(
          children: [
            const AppSkeleton.circle(),
            AppSpace.md.wBox,
            const Expanded(child: AppSkeleton(height: 16)),
          ],
        ),
      ];

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: StringManager.kitLibrary.tr(),
      body: ListView(
        padding: EdgeInsetsDirectional.symmetric(
          horizontal: AppSpace.lg.w,
          vertical: AppSpace.lg.h,
        ),
        children: [
          _controls(),
          _title(StringManager.kitButtons.tr()),
          ..._buttons(),
          _title(StringManager.kitFields.tr()),
          ..._fields(),
          _title(StringManager.kitRows.tr()),
          ..._rows(),
          _title(StringManager.kitChoices.tr()),
          ..._choices(),
          _title(StringManager.kitFeedback.tr()),
          ..._feedback(),
          _title(StringManager.kitStates.tr()),
          ..._states(),
          ...widget.extraSections,
          SizedBox(height: AppSpace.xl.h),
        ],
      ),
    );
  }
}
