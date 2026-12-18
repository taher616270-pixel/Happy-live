import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/constants/end_points.dart';

void main() {
  setUp(() => EndPoints.setStorageBaseUrl('http://127.0.0.1:8789'));

  test('a relative path gets the storage base once', () {
    expect(EndPoints.getImage('files/a.svga'), 'http://127.0.0.1:8789/files/a.svga');
  });

  test('resolving twice gives the same address (an http base is not glued on again)', () {
    final once = EndPoints.getImage('files/a.svga');
    expect(EndPoints.getImage(once), once);
  });

  test('an https address is left alone', () {
    expect(EndPoints.getImage('https://cdn.example/a.png'), 'https://cdn.example/a.png');
  });

  test('empty stays empty', () {
    expect(EndPoints.getImage(''), '');
    expect(EndPoints.getImage(null), '');
  });
}
