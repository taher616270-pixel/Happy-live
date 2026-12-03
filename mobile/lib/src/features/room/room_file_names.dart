import 'dart:math' as math;

String generateRandomFileName({String extension = ''}) {
  final random = math.Random();
  final timestamp = DateTime.now().millisecondsSinceEpoch;
  final randomPart = random.nextInt(1000000); // random number up to 6 digits
  return "file_${timestamp}_$randomPart$extension";
}
