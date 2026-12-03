/// One country that has streams on air now and how many (`GET live/streams/countries`: `{country_id, streams}`).
class LiveCountryCount {
  const LiveCountryCount({required this.countryId, required this.streams});

  factory LiveCountryCount.fromJson(Map<String, dynamic> json) => LiveCountryCount(
        countryId: (json['country_id'] as num?)?.toInt() ?? 0,
        streams: (json['streams'] as num?)?.toInt() ?? 0,
      );

  final int countryId;
  final int streams;
}
