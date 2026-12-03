import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/domain/country_entity.dart';

class CountryModel extends CountryEntity {
  const CountryModel({
    super.id,
    super.name,
    super.photo,
    super.lang,
    super.phoneCode,
    super.iso,
    super.nameEn,
    super.supporters,
  });

  /// The catalog ships every language's name in `translations`; the user sees
  /// the one for the app's language, English when that language is missing.
  /// Payloads without `translations` (the per-user country)
  /// already carry `name` in the request's language.
  static String localizedName(Map<String, dynamic> json) {
    final translations = json['translations'];
    if (translations is! Map) return parseValue<String>(json['name'], '');
    final own = translations[AppLanguage.code];
    if (own is String && own.trim().isNotEmpty) return own;
    final english = parseValue<String>(json['e_name'], '');
    return english.isNotEmpty ? english : parseValue<String>(json['name'], '');
  }

  factory CountryModel.fromJson(Map<String, dynamic> json) =>
      CountryModel(
        id: parseValue<int>(json['id'], 0),
        name: localizedName(json),
        photo: parseValue<String>(json['flag'], ''),
        lang: parseValue<String>(json['lang'], ''),
        phoneCode: parseValue<String>(json['phone_code'], ''),
        iso: parseValue<String>(json['iso'], ''),
        nameEn: parseValue<String>(json['e_name'], ''),
        supporters: (json['supporters'] is List ? json['supporters'] as List<dynamic> : null)
            ?.whereType<Map<String, dynamic>>()
            .map((e) => SupporterModel.fromJson(e))
            .toList() ??
            [],
      );
}

class SupporterModel extends SupporterEntity {
  const SupporterModel({
    super.id,
    super.uid,
    super.name,
    super.avatar,
    super.total,
  });

  factory SupporterModel.fromJson(Map<String, dynamic> json) =>
      SupporterModel(
        id: parseValue<int>(json['id'], 0),
        uid: parseValue<String>(json['uid'], ''),
        name: parseValue<String>(json['name'], ''),
        avatar: parseValue<String>(json['avatar'], ''),
        total: parseValue<int>(json['total'], 0),
      );
}
