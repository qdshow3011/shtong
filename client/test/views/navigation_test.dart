import 'package:shtong/common/app_localizations.dart';
import 'package:shtong/common/l10n_labels.dart';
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

  test('the main menu is the five fixed entries on desktop and mobile', () {
    for (final capturing in [false, true]) {
      for (final mode in [
        NavigationItemMode.desktop,
        NavigationItemMode.mobile,
      ]) {
        expect(labelsFor(mode, capturing: capturing), [
          PageLabel.dashboard,
          PageLabel.proxies,
          PageLabel.ai,
          PageLabel.userCenter,
          PageLabel.tools,
        ], reason: '$mode capturing=$capturing');
      }
    }
  });

  test('mobile takes the short menu labels, desktop the full ones', () {
    loadAppLocalizations(const Locale('zh'));
    addTearDown(() => loadAppLocalizations(const Locale('en')));
    expect(PageLabel.dashboard.labelFor(isMobile: true), '一键连接');
    expect(PageLabel.dashboard.labelFor(isMobile: false), '一键连接VPN');
    expect(PageLabel.ai.labelFor(isMobile: true), 'AI应用');
    expect(PageLabel.ai.labelFor(isMobile: false), '精选大模型应用');
    expect(PageLabel.userCenter.labelFor(isMobile: true), '用户中心');
    expect(PageLabel.userCenter.labelFor(isMobile: false), '用户中心');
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
