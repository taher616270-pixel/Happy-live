import 'package:general/src/features/moment/data/moment_feed_source.dart';
import 'package:share_plus/share_plus.dart';

/// Opens the system share sheet for a moment's link and tells the server about the share only when the person really shared: a sheet closed
/// with nothing sent (dismissed) is no share. The one place the moment's three share buttons (the feed card, the profile list, the moment screen) go through.
/// Returns whether a share was counted.
Future<bool> shareMoment({required MomentFeedSource source, required int momentId, required Uri link, required String subject}) async {
  final result = await SharePlus.instance.share(ShareParams(uri: link, subject: subject));
  if (result.status == ShareResultStatus.dismissed) return false;
  source.recordShare(momentId);
  return true;
}
