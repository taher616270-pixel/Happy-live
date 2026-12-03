import 'dart:async';

import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart' show HomeTabBodyArgs;
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/live/data/live_country_count.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/features/live/live_slice.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/home/live_no_streams_now.dart';

/// The home's "Global" list: the countries that have a stream on air now, the one with most streams first, each with its flag, its name and how many. A tap
/// closes the list and opens that country's streams ([LiveCountryPage]). The server says which countries and how many (`GET live/streams/countries`); the
/// name and the flag are the world list's (the `country.picker` place), so a country the list does not know is not drawn.
class LiveCountryList extends StatefulWidget {
  /// [asSheet] false draws it as the body of a page (the broadcast page's Global tab): no rounded panel of its own, the list fills the page, and a tap leaves the page where it is.
  const LiveCountryList({super.key, this.asSheet = true});

  final bool asSheet;

  @override
  State<LiveCountryList> createState() => _LiveCountryListState();
}

class _LiveCountryListState extends State<LiveCountryList> {
  late final ValueListenable<List<Map<String, Object?>>> _world = PlaceValue.list<Map<String, Object?>>('country.picker', 'items');
  List<LiveCountryCount>? _counts;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    unawaited(Places.call('country.picker', {'op': 'ensure_loaded'}));
    unawaited(_load());
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    final result = await di<LiveRoomApi>().countries();
    if (!mounted) return;
    result.fold(
      (_) => setState(() => _failed = true),
      (response) => setState(() => _counts = response.data ?? const []),
    );
  }

  @override
  Widget build(BuildContext context) {
    final counts = _counts;
    final sheet = widget.asSheet;
    return Container(
      constraints: sheet ? BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.7) : null,
      decoration: sheet ? BoxDecoration(color: AppRole.surface, borderRadius: AppRadius.sheet.radius) : null,
      child: counts == null
          ? (_failed
              ? AppAsyncView(reqState: RequestState.error, title: LiveStrings.noRooms.tr(), subTitle: LiveStrings.noRoomsMsg.tr(), onTap: _load, childEmpty: const SizedBox(), child: const SizedBox.shrink())
              : const Padding(padding: EdgeInsets.all(AppSpace.xxl), child: AppLoading.inline()))
          : ValueListenableBuilder<List<Map<String, Object?>>>(
              valueListenable: _world,
              builder: (context, world, _) {
                final rows = <(Map<String, Object?>, int)>[
                  for (final c in counts)
                    if (world.where((w) => w['id'] == c.countryId).firstOrNull case final country?) (country, c.streams),
                ];
                if (rows.isEmpty) return const LiveNoStreamsNow();
                return ListView.builder(
                  shrinkWrap: sheet,
                  padding: context.paddingSymmetric(vertical: AppSpace.md),
                  itemCount: rows.length,
                  itemBuilder: (context, i) => _CountryRow(country: rows[i].$1, streams: rows[i].$2, closeFirst: sheet),
                );
              },
            ),
    );
  }
}

class _CountryRow extends StatelessWidget {
  const _CountryRow({required this.country, required this.streams, required this.closeFirst});

  final Map<String, Object?> country;
  final int streams;

  /// The list is a sheet: it closes before the country's page opens.
  final bool closeFirst;

  @override
  Widget build(BuildContext context) {
    final name = AppLanguage.pickLocalized(country['name'] as String?, country['nameEn'] as String?);
    return MultiTapCard(
      onTap: () {
        final navigator = Navigator.of(context);
        if (closeFirst) navigator.pop();
        navigator.push(MaterialPageRoute<void>(builder: (_) => LiveCountryPage(country: country)));
      },
      child: Padding(
        key: ValueKey('live_country_${country['id']}'),
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
        child: Row(
          children: [
            PlaceView('user.flag', args: {'iso': country['iso'], 'photo': country['photo'], 'ignoreHidden': true, 'width': 28.0, 'height': 20.0, 'padEnd': AppSpace.md.w}),
            Expanded(child: Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.w600.colorExt(AppRole.textPrimary))),
            Text('$streams', key: const ValueKey('live_country_streams'), style: context.bodyMedium.w700.colorExt(AppRole.accent)),
          ],
        ),
      ),
    );
  }
}

/// One country's streams on air, as the home's own grid of the live card ([LiveSlices.body] for the country slice).
class LiveCountryPage extends StatelessWidget {
  const LiveCountryPage({super.key, required this.country});

  final Map<String, Object?> country;

  @override
  Widget build(BuildContext context) {
    final name = AppLanguage.pickLocalized(country['name'] as String?, country['nameEn'] as String?);
    final id = country['id'] is int ? country['id']! as int : int.tryParse('${country['id']}');
    return AppScaffold(
      title: name,
      body: (id == null ? null : LiveSlices.body(LiveSlice.country, const HomeTabBodyArgs(horizontalPadding: AppSpace.sm), countryId: id)) ?? const LiveNoStreamsNow(),
    );
  }
}
