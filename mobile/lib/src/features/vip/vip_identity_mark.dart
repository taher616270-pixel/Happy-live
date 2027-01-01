import 'package:flutter/material.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart' show ApiClient, EndPoints;
import 'package:general/src/core/widgets/identity/identity_directory.dart';
import 'package:general/src/core/widgets/identity/identity_mark_box.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';
import 'package:general/src/features/vip/vip_look.dart';

/// What the identity row draws for a VIP: the still picture (`vip_img`), its animation and the type the server says it is (`vip_anim`,
/// `vip_anim_type`), and the width / height of the badge (`vip_aspect`, null when the server could not read it).
class VipMark {
  const VipMark({required this.image, this.animation = '', this.animationType = '', this.aspect});

  final String image;
  final String animation;
  final String animationType;
  final double? aspect;

  bool get animated => animation.isNotEmpty;

  /// A badge whose shape nobody told is drawn in this box (3:1, the shape of the plates): the picture is fitted in it, never stretched.
  static const double fallbackAspect = 3;

  double get boxAspect => aspect != null && aspect! > 0 ? aspect! : fallbackAspect;
}

/// The mark of [extras]'s `vip` block, null when the user wears no VIP icon.
VipMark? vipMarkOf(UserExtras? extras) => vipMarkOfLoaded(extras?.object(vipExtrasKey));

/// The VIP badge in the identity row: first mark of the row (before the levels), animated when the server sent an animation (paused off
/// screen), in its own shape and never stretched. Nothing for a user with no VIP.
final IdentityMarkEntry vipIdentityMarkEntry = IdentityMarkEntry(
  id: 'vip',
  order: 0,
  feature: 'vip',
  builder: (context, subject, style) {
    final mark = vipMarkOfLoaded(subject.loaded['vip']) ?? vipMarkOf(subject.extras);
    if (mark == null) return null;
    final height = style.height;
    final width = height * mark.boxAspect;
    final Widget picture = mark.animated
        ? AnimatedAsset.auto(
            url: mark.animation,
            type: mark.animationType,
            width: width,
            height: height,
            fit: BoxFit.contain,
            pauseWhenHidden: true,
          )
        : ImageViewWidget(url: mark.image, width: width, height: height, boxFit: BoxFit.contain);
    return [
      IdentityMarkBox(
        height: height,
        aspect: mark.boxAspect,
        child: SizedBox(width: width, height: height, child: picture),
      ),
    ];
  },
);

/// The mark of a `vip` block (`{vip_img, vip_anim, vip_anim_type, vip_aspect}`): the user's extras hold one, and so does what a data source loaded for a row.
VipMark? vipMarkOfLoaded(Map<String, Object?>? data) {
  if (data == null) return null;
  final image = '${data['vip_img'] ?? ''}';
  final animation = '${data['vip_anim'] ?? ''}';
  if (image.isEmpty && animation.isEmpty) return null;
  final aspect = data['vip_aspect'];
  return VipMark(
    image: image,
    animation: animation,
    animationType: '${data['vip_anim_type'] ?? ''}',
    aspect: aspect is num ? aspect.toDouble() : double.tryParse('${aspect ?? ''}'),
  );
}

/// Reads the badges of the people of a list in one call: `GET vip/identity?user_ids[]=..` answers `{id: {vip_img, vip_anim, vip_anim_type, vip_aspect}}`.
/// [fetch] makes the call (the ids as the server wants them) and answers the decoded body; a failed call gives nothing and the rows keep what their extras hold.
IdentityDataSource vipIdentityDataSource(Future<Object?> Function(List<String> userIds) fetch) => IdentityDataSource(
      id: 'vip',
      order: 0,
      feature: 'vip',
      maxBatch: 50,
      load: (ids) async {
        final body = await fetch(ids);
        final data = body is Map ? body['data'] : null;
        if (data is! Map) return const <String, Map<String, Object?>>{};
        return {
          for (final e in data.entries)
            if (e.value is Map) '${e.key}': Map<String, Object?>.from(e.value as Map),
        };
      },
    );

/// The call behind the source: `GET vip/identity?user_ids[]=..` through the app's one network door ([ApiClient]); a failed call answers null (the rows keep their extras).
Future<Object?> vipIdentityFetch(List<String> ids, {ApiClient? api}) async {
  final answer = await (api ?? ApiClient()).get('${EndPoints.baseURL}/vip/identity', queryParameters: {'user_ids[]': ids});
  return answer.fold((_) => null, (response) => response.data);
}
