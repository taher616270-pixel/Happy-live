import 'package:google_sign_in/google_sign_in.dart';
import 'dart:io';

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/advanced_login/google/data/google_failures.dart';
import 'package:general/src/features/advanced_login/google/data/google_model.dart';
import 'package:general/src/features/advanced_login/google/data/google_sign_in_factory.dart';
import 'package:general/src/features/advanced_login/advanced_login_strings.dart';
import 'package:http/http.dart' as http;
import 'package:path/path.dart';
import 'package:path_provider/path_provider.dart';

/// The Google sign-in round trip: the account picker (the panel's client id when set), the photo, then the server's `google` login.
class GoogleSignInDataSource {
  GoogleSignInDataSource({required this.dio});

  final DioFactory dio;

  Future<BaseResponse<GoogleModel>> signIn({bool isMulti = false}) async {
    try {
      // White-label: serverClientId comes from the panel when set (falls back
      // to the bundled google-services.json identity when blank).
      final google = GoogleSignInFactory.create();
      await google.signOut();

      final GoogleSignInAccount? user;
      try {
        user = await google.signIn();
      } on PlatformException catch (error) {
        throw googleFailureOf(error);
      }

      if (user == null) {
        throw googleFailure(AdvancedLoginStrings.canceled);
      }

      final googleAuth = await user.authentication;
      final idToken = googleAuth.idToken ?? '';
      String? notificationId;
      final String deviceId = await dio.ensureDeviceId();
      Methods.printLog("✅ Device ID = $deviceId");

      try {
        notificationId = await FirebaseMessaging.instance.getToken();
        Methods.printLog("✅ FCM token = ${notificationId ?? 'null'}");
      } catch (error) {
        Methods.printLog("❌ Error getting FCM token: $error");
        notificationId = null;
      }

      MultipartFile? googleImageFile;
      if (user.photoUrl != null && (user.photoUrl?.isNotEmpty == true)) {
        try {
          final response = await http.get(Uri.parse(user.photoUrl ?? ""));
          if (response.statusCode == 200) {
            final tempDir = await getTemporaryDirectory();
            final filePath = '${tempDir.path}/${basename(user.photoUrl ?? "")}';
            final file = File(filePath);
            await file.writeAsBytes(response.bodyBytes);
            googleImageFile = await MultipartFile.fromFile(
              file.path,
              filename: basename(file.path),
            );
          } else {
            Methods.printLog(
                "⚠️ Google photo URL returned status ${response.statusCode}");
          }
        } catch (e) {
          Methods.printLog("❌ Error downloading Google profile image: $e");
          googleImageFile = null;
        }
      }

      final formData = FormData.fromMap({
        "type": "google",
        "name": user.displayName ?? '',
        "email": user.email.isNotEmpty ? user.email : 'no-email',
        "google_image": googleImageFile,
        "id_token": idToken.isNotEmpty ? idToken : 'no-id-token',
        "google_id": user.id,
        "device_token": deviceId,
        "notification_id": notificationId ?? '',
        if (isMulti) "is_multi": true,
      });

      final response = await dio.post(EndPoints.login, data: formData);

      final rawData = response.data?['data'];
      if (rawData == null || rawData is! Map<String, dynamic>) {
        Methods.printLog("❌ Invalid Google login response: ${response.data}");
        throw const UnableToProcess();
      }

      final MyDataModel data = MyDataModel.fromJson(rawData);

      return BaseResponse<GoogleModel>.fromJson(
        response.data,
        fromJsonT: (_) => GoogleModel(data: data, googleID: user!),
      );
    } catch (error, stackTrace) {
      Methods.printLog("❌ Error in Google sign-in: $error\n$stackTrace");
      rethrow;
    }
  }
}
