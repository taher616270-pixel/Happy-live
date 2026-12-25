import 'package:general/src/features/profile/personal_data/presentation/widgets/country_flag_widget.dart';
import 'package:general/src/features/profile/personal_data/country_strings.dart';
import 'package:general/src/features/profile/personal_data/domain/country_entity.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/presentation/bloc/my_country_cubit.dart';

/// Where the user picks their country: from the sign-up form's country field (pre-selected with the server's
/// suggestion, one tap to confirm) and from their profile afterwards. A search box, a flag and the name in the app's
/// language.
///
/// [pickOnly]: the screen stores nothing and pops with the picked [CountryEntity] (the sign-up form sends it with the
/// rest of the form). Otherwise it pops with `true` once the new country is stored. [forced]: it cannot be left without a
/// stored country. A country the server set (`editable` false) is shown and nothing on it can change.
class CountryPickerPage extends StatefulWidget {
  const CountryPickerPage({super.key, this.pickOnly = false, this.forced = false});

  final bool pickOnly;

  /// The server asked for a country (`country_required`): no way back until one is stored.
  final bool forced;

  @override
  State<CountryPickerPage> createState() => _CountryPickerPageState();
}

class _CountryPickerPageState extends State<CountryPickerPage> {
  final TextEditingController _search = TextEditingController();
  late final MyCountryCubit _cubit = di<MyCountryCubit>();

  @override
  void initState() {
    super.initState();
    _load();
  }

  void _load() =>
      _cubit.load(region: PlatformDispatcher.instance.locale.countryCode, lockOnFailure: !widget.pickOnly);

  @override
  void dispose() {
    _search.dispose();
    _cubit.close();
    super.dispose();
  }

  Future<void> _save() async {
    if (widget.pickOnly) {
      final id = _cubit.state.selectedId;
      Navigator.pop(context, _cubit.state.countries.where((c) => c.id == id).firstOrNull);
      return;
    }
    final saved = await _cubit.save();
    if (!mounted) return;
    if (!saved) {
      AppToast.error(context, _cubit.state.message);
      return;
    }
    Navigator.pop(context, true);
  }

  List<CountryEntity> _visible(List<CountryEntity> all, int? selectedId) {
    final q = _search.text.trim().toLowerCase();
    if (q.isEmpty) {
      // The pre-selected country leads the list, so the suggestion is on screen.
      final picked = all.where((c) => c.id == selectedId).toList();
      return [...picked, ...all.where((c) => c.id != selectedId)];
    }
    return all
        .where((c) =>
            (c.name ?? '').toLowerCase().contains(q) ||
            (c.nameEn ?? '').toLowerCase().contains(q) ||
            (c.iso ?? '').toLowerCase() == q)
        .toList();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MyCountryCubit, MyCountryState>(
        bloc: _cubit,
        builder: (context, state) {
          final shown = _visible(state.countries, state.selectedId);
          return PopScope(
            canPop: !widget.forced,
            child: AppScaffold(
            title: UserCountryStrings.country.tr(),
            leading: widget.forced ? const SizedBox.shrink() : null,
            body: Column(
              children: [
                TextWidget(
                  (widget.forced ? UserCountryStrings.pickToContinue : UserCountryStrings.selectCountry).tr(),
                  padding: context.paddingSymmetric(horizontal: 15),
                  style: context.bodyMedium
                      .copyWith(color: ColorManager.textPrimary),
                ),
                _SearchField(
                  controller: _search,
                  onChanged: (_) => setState(() {}),
                ),
                // The own-country answer is on its way (a loader), or it failed (its words and a retry): the rows are locked meanwhile.
                if (state.loadState == RequestState.loaded && !state.mineLoaded)
                  !state.mineFailed
                      ? const AppLoading.inline()
                      : Padding(
                          padding: context.paddingSymmetric(horizontal: 15, vertical: 8),
                          child: Row(
                            children: [
                              Expanded(child: TextWidget(state.mineError, style: context.bodyMedium.copyWith(color: AppRole.dangerText))),
                              AppButton(label: StringManager.tryAgain, onPressed: _load, variant: AppButtonVariant.ghost, size: AppButtonSize.sm, expand: false),
                            ],
                          ),
                        ),
                Expanded(
                  child: AppAsyncView(
                    reqState: state.loadState,
                    title: UserCountryStrings.noCountries.tr(),
                    subTitle: UserCountryStrings.noCountriesSubTitle.tr(),
                    onTap: _load,
                    child: ListView.builder(
                      keyboardDismissBehavior:
                          ScrollViewKeyboardDismissBehavior.onDrag,
                      itemCount: shown.length,
                      itemBuilder: (context, index) => _CountryRow(
                        country: shown[index],
                        selected: shown[index].id == state.selectedId,
                        onTap: state.editable && state.mineLoaded
                            ? () {
                                _cubit.select(shown[index].id ?? 0);
                                // Pick-only (sign-up form): the tap itself
                                // applies and returns, no confirm needed.
                                if (widget.pickOnly) _save();
                              }
                            : null,
                      ),
                    ),
                  ),
                ),
              ],
            ),
            bottomNavigationBar: Padding(
              padding:
                  context.paddingSymmetric(horizontal: 70.w, vertical: 30.h),
              child: AppButton(
                label: (state.editable
                        ? (widget.pickOnly ? StringManager.confirm : StringManager.save)
                        : UserCountryStrings.notEditable)
                    .tr(),
                isLoading: state.saveState == RequestState.loading,
                onPressed: state.selectedId == null || !state.editable || !state.mineLoaded ? null : _save,
              ),
            ),
          ));
        },
    );
  }
}

class _SearchField extends StatelessWidget {
  const _SearchField({required this.controller, required this.onChanged});

  final TextEditingController controller;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: 15, vertical: 10),
      child: AppSearchField(
        controller: controller,
        onChanged: onChanged,
      ),
    );
  }
}

class _CountryRow extends StatelessWidget {
  const _CountryRow({
    required this.country,
    required this.selected,
    required this.onTap,
  });

  final CountryEntity country;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: context.paddingSymmetric(horizontal: 15, vertical: 10),
        child: Row(
          children: [
            SizedBox(
              height: 35.h,
              width: 35.h,
              child: CountryFlagWidget(
                iso: country.iso,
                fallbackUrl: country.photo,
                height: 35.h,
                width: 35.h,
              ),
            ),
            12.wBox,
            Expanded(
              child: Text(
                country.name ?? '',
                style: context.bodyMedium.w600.colorExt(selected
                    ? AppRole.actionInk
                    : ColorManager.secondaryText),
              ),
            ),
            if (selected)
              Icon(Icons.check_circle, color: AppRole.actionInk, size: 22.h),
          ],
        ),
      ),
    );
  }
}
