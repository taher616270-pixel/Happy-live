import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import 'utd_api_client.dart';

/// The quality-report endpoint (`POST /api/v1/quality`), through the kit's own HTTP client.
///
/// The body, the field names and their order are the SDK's (`utd_stream_sdk`, S-11), so the kit and the SDK send
/// byte-identical reports (golden files). Sent as BACKGROUND: an expired token is not renewed on its behalf. A
/// report is worthless the moment it fails, and on a 15-second timer it was doing real harm: 17,506 of
/// production's 17,553 expiry refusals in three days came from this one endpoint.
class UTDQualityApi extends sdk.UTDQualityApi {
  UTDQualityApi(UTDApiClient client)
      : super.withSender((path, body) async {
          await client.post(path, data: body, background: true);
        });
}
