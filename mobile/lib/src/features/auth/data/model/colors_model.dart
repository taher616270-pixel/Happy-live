import 'package:general/src/core/utils/methods.dart';

import '../../domain/entities/colors_entity.dart';

class ColorsModel extends ColorsEntity {
  const ColorsModel({super.background, super.navIcons, super.palette});

  factory ColorsModel.fromJson(Map<String, dynamic> json) {
    return ColorsModel(
      background: json['background'] is Map<String, dynamic>
          ? BackgroundDataModel.fromJson(json['background'])
          : null,
      navIcons: _parseNavIcons(json['nav_icons']),
      palette: json['palette'] is Map ? Map<String, dynamic>.from(json['palette']) : null,
    );
  }

  /// Parse the ordered `nav_icons` array of {active, inactive} URL objects.
  /// Tolerates a missing/old-shape payload (the previous flat list of URLs):
  /// a bare string element becomes the icon's active URL with no inactive.
  static List<NavIconModel> _parseNavIcons(dynamic raw) {
    if (raw is! List) return const [];
    return raw.map<NavIconModel>((e) {
      if (e is Map) {
        return NavIconModel(
          active: parseValue<String>(e['active'], ''),
          inactive: parseValue<String>(e['inactive'], ''),
        );
      }
      return NavIconModel(active: parseValue<String>(e, ''));
    }).toList();
  }
}

class NavIconModel extends NavIconEntity {
  const NavIconModel({super.active, super.inactive});
}

class BackgroundDataModel extends BackgroundDataEntity {
  const BackgroundDataModel({super.value, super.type});

  factory BackgroundDataModel.fromJson(Map<String, dynamic> json) =>
      BackgroundDataModel(
        value: parseValue<String>(json['value'], ''),
        type: parseValue<String>(json['type'], ''),
      );
}
