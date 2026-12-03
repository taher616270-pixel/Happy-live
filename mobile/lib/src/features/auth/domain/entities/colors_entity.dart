import 'package:equatable/equatable.dart';

/// What the app reads of the panel's colours answer: the body background, the nav icons and the palette. Every colour
/// the screens paint is an `AppRole` computed from the palette's six colours.
class ColorsEntity extends Equatable {
  final BackgroundDataEntity? background;

  /// Ordered bottom-nav icon URLs from the admin panel, one per tab, each with an active and an inactive URL. Empty
  /// list when the backend shipped no icons; an individual URL is '' when that state is unset.
  final List<NavIconEntity> navIcons;

  /// The panel's colour roles in both looks (`palette` of the answer: `{version, light, dark}`), raw; null when the
  /// server predates it.
  final Map<String, dynamic>? palette;

  const ColorsEntity({
    this.background,
    this.navIcons = const [],
    this.palette,
  });

  @override
  List<Object?> get props => [background, navIcons, palette];
}

class NavIconEntity extends Equatable {
  final String active;
  final String inactive;

  const NavIconEntity({this.active = '', this.inactive = ''});

  @override
  List<Object?> get props => [active, inactive];
}

class BackgroundDataEntity extends Equatable {
  final String? value; // color or URL
  final String? type; // "color" or "image"

  const BackgroundDataEntity({this.value, this.type});

  @override
  List<Object?> get props => [value, type];
}
