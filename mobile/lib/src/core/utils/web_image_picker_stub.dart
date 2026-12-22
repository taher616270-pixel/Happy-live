import 'package:image_picker/image_picker.dart';

/// Off the web the platform picker does the picking; this is never called.
Future<XFile?> pickWebImage({required bool camera}) async => null;
