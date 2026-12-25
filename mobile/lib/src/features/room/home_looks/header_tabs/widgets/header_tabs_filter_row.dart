import 'package:general/src/components/list_layout/list_layout.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/room_country_sheet.dart';

class HeaderTabsFilterRow extends StatefulWidget {
  final VoidCallback? onViewToggled;

  /// The home's bloc the country sheet asks for the picked country's rooms (null: the app's one).
  final HomeBloc? bloc;
  const HeaderTabsFilterRow({super.key, this.onViewToggled, this.bloc});

  @override
  State<HeaderTabsFilterRow> createState() => _HeaderTabsFilterRowState();
}

class _HeaderTabsFilterRowState extends State<HeaderTabsFilterRow> {
  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: 10, vertical: 8),
      child: Row(
        children: [
          GestureDetector(
            onTap: () {
              setState(() {
                ListLayout.toggle();
              });
              widget.onViewToggled?.call();
            },
            child: Icon(
              ListLayout.isGrid
                  ? Icons.grid_view_rounded
                  : Icons.view_list_rounded,
              color: ColorManager.textPrimary,
              size: 22.h,
            ),
          ),
          10.wBox,
          // Globe + arrow - opens country filter dialog
          GestureDetector(
            onTap: () {
              showRoomCountrySheet(context, bloc: widget.bloc, withGlobal: true);
            },
            child: Container(
              padding: context.paddingSymmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(
                color: ColorManager.fieldFill,
                borderRadius: 20.radius,
              ),
              child: ValueListenableBuilder<Map<String, Object?>?>(
      valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
      builder: (context, selectedCountry, _) {
                  final countryName = selectedCountry == null
                      ? null
                      : AppLanguage.pickLocalized(
                          (selectedCountry['name'] as String?),
                          (selectedCountry['nameEn'] as String?),
                        );

                  return Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.arrow_drop_down,
                        color: ColorManager.textPrimary,
                        size: 18.h,
                      ),
                      AppSpace.xs.wBox,
                      if (countryName != null && countryName.isNotEmpty) ...[
                        Text(
                          countryName,
                          style: TextStyle(
                            color: ColorManager.textPrimary,
                            fontSize: 12.sp,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                        AppSpace.xs.wBox,
                      ],
                      Icon(
                        Icons.public,
                        color: ColorManager.primary,
                        size: 18.h,
                      ),
                    ],
                  );
                },
              ),
            ),
          ),
          const Spacer(),
          // توصية label
          Text(
            HomeLooksStrings.recommendLabel.tr(),
            style: TextStyle(
              color: ColorManager.textPrimary,
              fontSize: 16.sp,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}
