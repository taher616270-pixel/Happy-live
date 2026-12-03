import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// Localization delegates a feature adds to the app's `MaterialApp`, for a widget
/// package it uses that ships its own texts (a phone field, a country list).
/// The base appends the visible ones to the delegates of the app's language setup.
class AppLocalizationDelegates implements SlotEntry {
  const AppLocalizationDelegates({
    required this.id,
    required this.delegates,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final Iterable<LocalizationsDelegate<dynamic>> delegates;
}

final SlotRegistry<AppLocalizationDelegates> appLocalizationDelegates =
    SlotRegistry<AppLocalizationDelegates>('app.localization_delegates');
