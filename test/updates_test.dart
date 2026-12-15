import 'package:flutter_test/flutter_test.dart';
import 'package:scharge_app/core/updates.dart';

void main() {
  test('only a higher version shows the update screen', () {
    expect(isNewer('1.4.1', '1.4.0'), isTrue);
    expect(isNewer('1.5.0', '1.4.9'), isTrue);
    expect(isNewer('2.0.0', '1.12.3'), isTrue);
    expect(isNewer('1.4.0', '1.4.0'), isFalse);
    expect(isNewer('1.3.9', '1.4.0'), isFalse);
    expect(isNewer('1.4.10', '1.4.9'), isTrue);
    expect(isNewer('1.4.1+7', '1.4.0+6'), isTrue);
    expect(isNewer('1.4.0+7', '1.4.0+6'), isTrue);
    expect(isNewer('1.4.1+7', '1.4.1+7'), isFalse);
    expect(isNewer('1.4.0', '1.4.0+6'), isFalse); // no build on the server: same version
    expect(isNewer('', '1.4.0+6'), isFalse);
  });

  test('version.json version and build make one version', () {
    expect(offeredVersion({'version': '1.4.1', 'build': 7}), '1.4.1+7');
    expect(offeredVersion({'version': '1.4.1'}), '1.4.1');
  });
}
