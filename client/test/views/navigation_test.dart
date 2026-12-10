import 'package:shtong/enum/enum.dart';
import 'package:shtong/views/navigation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('no navigation view carries a global key of its own', (
    tester,
  ) async {
    late BuildContext context;
    await tester.pumpWidget(
      Builder(
        builder: (value) {
          context = value;
          return const SizedBox();
        },
      ),
    );

    final items = navigation.getItems(openLogs: true, hasProxies: true);

    for (final item in items) {
      expect(item.builder(context).key, isNot(isA<GlobalKey>()));
    }
  });

  List<PageLabel> labelsFor(
    NavigationItemMode mode, {
    bool capturing = false,
  }) => [
    for (final item in navigation.getItems(
      openLogs: true,
      hasProxies: true,
      capturing: capturing,
    ))
      if (item.modes.contains(mode)) item.label,
  ];

  test('the main menu is the four fixed entries on desktop and mobile', () {
    for (final capturing in [false, true]) {
      for (final mode in [
        NavigationItemMode.desktop,
        NavigationItemMode.mobile,
      ]) {
        expect(labelsFor(mode, capturing: capturing), [
          PageLabel.dashboard,
          PageLabel.proxies,
          PageLabel.ai,
          PageLabel.tools,
        ], reason: '$mode capturing=$capturing');
      }
    }
  });

  test('logs open from the tools list alone', () {
    for (final mode in NavigationItemMode.values) {
      expect(
        labelsFor(mode).contains(PageLabel.logs),
        mode == NavigationItemMode.more,
        reason: '$mode',
      );
    }
  });

  test('requests and resources stay reachable from the tools list', () {
    expect(labelsFor(NavigationItemMode.moreFull), [PageLabel.requests]);
    expect(
      labelsFor(NavigationItemMode.more),
      containsAll([PageLabel.resources, PageLabel.logs]),
    );
  });
}
