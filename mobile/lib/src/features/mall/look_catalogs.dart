import 'dart:convert';

import 'package:general/src/components/utd_stream/catalog_lookup.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/data/model/vip_frames_model.dart';
import 'package:general/src/features/mall/data/model/wabbles_model.dart';
import 'package:general/src/features/mall/look_caches.dart';
import 'package:general/src/features/mall/presentation/catalogs/get_vip_frames_bloc/get_vip_frames_bloc.dart';

/// The catalogs other screens look up by id through [CatalogLookup].
abstract final class LookCatalogs {
  const LookCatalogs._();

  static const String profileFrame = 'profile_frame';
  static const String entrance = 'entrance';

  static void register() {
    CatalogLookup.provide(
      profileFrame,
      feature: 'mall',
      find: (id) => _frames().where((f) => f.id == id).map(_fromFrame).firstOrNull,
      findByImage: (image) =>
          _frames().where((f) => f.image == image).map(_fromFrame).firstOrNull,
      refresh: _freshFrames,
    );
    CatalogLookup.provide(
      entrance,
      feature: 'mall',
      find: (id) => _wabbles()
          .where((w) => w.id == id)
          .map((w) => CatalogItem(
                id: w.id ?? 0,
                image: w.image ?? '',
                imageType: w.imageType ?? '',
                keyJson: w.keyJson ?? const {},
              ))
          .firstOrNull,
    );
  }

  /// The values the app-check carries so the server says what changed since.
  static void registerAppCheckParams() {
    void param(String key, LookStamp stamp) => Places.register(
          appCheckParamsPlace,
          PlaceEntry(id: key, feature: 'mall', data: {
            'read': () => stamp.read(),
          }),
        );
    param('profile_frames', LookStamp.profileFrame);
    param('frame_time', LookStamp.mallFrame);
    param('wabbles_frame_time', LookStamp.wabbles);
    param('intro_time', LookStamp.intro);
  }

  static CatalogItem _fromFrame(VipFramesModel f) => CatalogItem(
        id: f.id ?? 0,
        image: f.image ?? '',
        imageType: f.imageType ?? '',
        isHalf: f.isHalfFrame ?? false,
      );

  static List<VipFramesModel> _frames() {
    final raw = HiveManager().getData(LookCaches.framesBox, LookCaches.vipFramesKey);
    if (raw == null) return const [];
    try {
      final list = jsonDecode(raw);
      if (list is! List) return const [];
      return [for (final item in list) VipFramesModel.fromJson(item)];
    } catch (_) {
      return const [];
    }
  }

  static List<WabblesModel> _wabbles() {
    final raw = HiveManager().getData(LookCaches.wabblesBox, LookCaches.wabblesKey);
    if (raw == null) return const [];
    try {
      final list = jsonDecode(raw);
      if (list is! List) return const [];
      return [for (final item in list) WabblesModel.fromJson(item)];
    } catch (_) {
      return const [];
    }
  }

  static Future<List<CatalogItem>> _freshFrames() async {
    final bloc = GetIt.instance<GetVipFramesBloc>();
    final done = bloc.stream.firstWhere((s) =>
        s.requestState == RequestState.loaded ||
        s.requestState == RequestState.error);
    bloc.add(GetVipFramesEvent());
    final state = await done.timeout(const Duration(seconds: 10));
    return [for (final f in state.data ?? const <VipFramesModel>[]) _fromFrame(f)];
  }
}
