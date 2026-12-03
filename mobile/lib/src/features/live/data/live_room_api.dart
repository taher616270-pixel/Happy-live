import 'package:general/src/features/live/live_end_points.dart';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/data/live_country_count.dart';
import 'package:general/src/features/live/live_slice.dart';
import 'package:general/src/core/index.dart';

/// The two calls a broadcast host makes on his own stream: end it,
/// and edit its title / intro / cover. The live feature owns these calls so it
/// does not reach into the audio room's data source for them.
class LiveRoomApi {
  LiveRoomApi(this._dio);

  final DioFactory _dio;

  /// Delists the broadcast immediately (`is_live=0`, presence cleared).
  Future<void> endLive() async {
    await _dio.post(LiveEndPoints.endLive);
  }

  /// Takes [userId] out of the stream (`POST live/streams/{stream_id}/kick`): [type] `kick` is a timed removal of [minutes], `ban` a ban.
  /// The server decides who may (owner, or an admin with the power) and refuses the VIP protected ones; its message is in the failure.
  /// A ban has no minutes (the server refuses 0): only a kick carries them.
  ResultFuture<String> kick({required String streamId, required String userId, String type = 'kick', int minutes = 5}) {
    return execute<String>(() async {
      final response = await _dio.post(
        LiveEndPoints.kick(streamId),
        data: {'user_id': userId, 'type': type, if (type == 'kick') 'minutes': minutes},
      );
      return (response.data is Map ? response.data['message'] : null)?.toString() ?? '';
    });
  }

  /// Who is banned from the stream (`GET live/streams/{stream_id}/bans`), the strongest ban of each person; a kick leaves the list when it runs out.
  ResultFuture<List<LiveBannedUser>> bans({required String streamId}) {
    return execute<List<LiveBannedUser>>(() async {
      final response = await _dio.get(LiveEndPoints.bans(streamId));
      final data = response.data is Map ? response.data['data'] : null;
      return (data is List ? data : const []).whereType<Map<String, dynamic>>().map(LiveBannedUser.fromJson).toList();
    });
  }

  /// Lifts a ban (`DELETE live/streams/{stream_id}/bans/{user_id}`).
  ResultFuture<String> unban({required String streamId, required String userId}) {
    return execute<String>(() async {
      final response = await _dio.delete(LiveEndPoints.ban(streamId, userId));
      return (response.data is Map ? response.data['message'] : null)?.toString() ?? '';
    });
  }

  /// The streams on air now (`GET live/streams`), a page of 15, ordered by the server.
  ResultFuture<BaseResponse<List<StreamModel>>> streams({int page = 1}) =>
      _page(LiveEndPoints.streams, page);

  /// Whether the broadcast page lists the live voice rooms (`GET live/streams/options`): false when the server says no or does not answer.
  Future<bool> showVoiceRooms() async {
    final result = await execute<bool>(() async {
      final response = await _dio.get(LiveEndPoints.listOptions);
      final data = response.data is Map ? response.data['data'] : null;
      return data is Map && data['show_voice_rooms'] == true;
    });
    return result.fold((_) => false, (on) => on);
  }

  /// A page of the voice rooms that are on now (`GET rooms`), each as the server sent it.
  ResultFuture<BaseResponse<List<Map<String, dynamic>>>> voiceRooms({int page = 1}) {
    return execute<BaseResponse<List<Map<String, dynamic>>>>(() async {
      final response = await _dio.get(LiveEndPoints.voiceRooms(page));
      return BaseResponse<List<Map<String, dynamic>>>.fromJson(
        response.data,
        fromJsonT: (json) => (json as List<dynamic>).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList(),
      );
    });
  }

  /// The reader's friends who are on air now (`GET live/streams/friends`), same shape as [streams].
  ResultFuture<BaseResponse<List<StreamModel>>> friendsOnAir({int page = 1}) =>
      _page(LiveEndPoints.friendsOnAir, page);

  /// The countries that have a stream on air now (`GET live/streams/countries`), the one with most first.
  ResultFuture<BaseResponse<List<LiveCountryCount>>> countries() {
    return execute<BaseResponse<List<LiveCountryCount>>>(() async {
      final response = await _dio.get(LiveEndPoints.countriesOnAir);
      return BaseResponse<List<LiveCountryCount>>.fromJson(
        response.data,
        fromJsonT: (json) => (json as List<dynamic>).map((e) => LiveCountryCount.fromJson(e as Map<String, dynamic>)).toList(),
      );
    });
  }

  /// One slice of the home's lists: the people the reader follows, the most watched now, or one country's, [perPage] to a page (the server's cap is 30).
  ResultFuture<BaseResponse<List<StreamModel>>> slice(LiveSlice slice, {int page = 1, int? countryId, int perPage = 30}) {
    final query = <String, Object>{
      if (slice == LiveSlice.trend) 'sort': 'trend',
      if (slice == LiveSlice.country && countryId != null) 'country_id': countryId,
    };
    return _page(slice == LiveSlice.follow ? LiveEndPoints.followedOnAir : LiveEndPoints.streams, page, extra: {...query, 'per_page': perPage});
  }

  ResultFuture<BaseResponse<List<StreamModel>>> _page(String url, int page, {Map<String, Object> extra = const {}}) {
    return execute<BaseResponse<List<StreamModel>>>(() async {
      final response = await _dio.get(url, queryParameters: {'page': page, ...extra});
      return BaseResponse<List<StreamModel>>.fromJson(
        response.data,
        fromJsonT: (json) => (json as List<dynamic>)
            .map((e) => StreamModel.item(e as Map<String, dynamic>))
            .toList(),
      );
    });
  }

  /// Opens the host's stream (`POST live/streams`): one row per host, so asking again returns the same stream. The title
  /// and intro are optional; the stream goes on air when the engine reports the host's video.
  ResultFuture<BaseResponse<StreamModel>> start({String? title, String? intro}) {
    return execute<BaseResponse<StreamModel>>(() async {
      final response = await _dio.post(
        LiveEndPoints.streams,
        data: {
          if (title != null) 'title': title,
          if (intro != null) 'intro': intro,
        },
      );
      final stream = StreamModel.item(response.data['data'] as Map<String, dynamic>);
      return BaseResponse.fromJson(response.data, fromJsonT: (json) => stream);
    });
  }

  /// Edits the stream (`PATCH live/streams/{stream_id}`): only what is passed changes, in one multipart call so the cover
  /// can ride along. The body is posted with `_method=PATCH` (PHP does not read a multipart PATCH body).
  ResultFuture<BaseResponse<StreamModel>> updateBroadcast({
    required String streamId,
    String? title,
    String? intro,
    File? cover,
    bool? chatTabsEnabled,
  }) {
    return execute<BaseResponse<StreamModel>>(() async {
      final fields = <String, dynamic>{
        '_method': 'PATCH',
        if (title != null) 'title': title,
        if (intro != null) 'intro': intro,
        if (chatTabsEnabled != null) 'chat_tabs_enabled': chatTabsEnabled ? 1 : 0,
      };
      if (cover != null) {
        fields['cover'] = await MultipartFile.fromFile(cover.path, filename: cover.path.split('/').last);
      }
      final response = await _dio.post(
        LiveEndPoints.stream(streamId),
        data: FormData.fromMap(fields),
      );
      final stream = StreamModel.fromJson(response.data['data']);
      return BaseResponse.fromJson(response.data, fromJsonT: (json) => stream);
    });
  }
}

/// One person banned from a stream; [expiresAt] is null for a ban that stays until it is lifted.
class LiveBannedUser {
  const LiveBannedUser({required this.userId, this.name, this.expiresAt});

  final String userId;
  final String? name;
  final DateTime? expiresAt;

  factory LiveBannedUser.fromJson(Map<String, dynamic> json) => LiveBannedUser(
        userId: '${json['user_id']}',
        name: json['name'] as String?,
        expiresAt: json['expires_at'] == null ? null : DateTime.tryParse('${json['expires_at']}'),
      );
}
