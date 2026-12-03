import 'package:flutter/widgets.dart';
import 'package:general/src/components/word_filter/word_filter.dart';
import 'package:general/src/components/word_filter/word_filter_service.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/typed_text_check.dart';
import 'package:get_it/get_it.dart';

/// The place a feature that lets people type to each other asks before it sends: data `allows` is a
/// `bool Function(String text)` (tells the user why when it says no).
const String wordFilterPlace = TypedTextCheck.place;

/// Loads the forbidden-word list when the app config arrives and answers the place above; a feature
/// reads the place with plain values and never imports this component.
class WordFilterModule implements FeatureModule, AppConfigAware {
  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async => WordFilterService.refresh();

  @override
  void registerDependencies(GetIt di) {
    Places.register(
      wordFilterPlace,
      const PlaceEntry(id: 'word_filter', data: {'allows': WordFilter.allows, 'allowsIn': WordFilter.allows}),
    );
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}
