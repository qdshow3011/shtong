import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:shtong/features/xboard/ai_view.dart';
import 'package:shtong/features/xboard/api_client.dart';
import 'package:shtong/features/xboard/models.dart';
import 'package:shtong/features/xboard/state.dart';
import 'package:shtong/state.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/test_app.dart';

class _Adapter implements HttpClientAdapter {
  _Adapter(this.routes);

  final Map<String, Object?> routes;
  final requests = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    final body = routes[options.uri.path];
    return ResponseBody.fromString(
      jsonEncode(body ?? {'status': 'fail', 'message': 'no route'}),
      body == null ? 404 : 200,
      headers: {
        'content-type': ['application/json; charset=utf-8'],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

Map<String, Object?> _ok(Object? data) => {'status': 'success', 'data': data};

Map<String, Object?> _overviewJson({bool entitlement = true}) {
  return {
    'entitlement': entitlement
        ? {
            'plan_name': 'AI标准版',
            'quota_cny_cents': 8000,
            'used_cny_cents': 1234,
            'reserved_cny_cents': 100,
            'extra_quota_cny_cents': 2000,
            'remaining_cny_cents': 8666,
            'key_limit': 5,
            'concurrency': 3,
            'rpm': 60,
            'expires_at': 1893456000,
          }
        : null,
    'models': [
      {
        'id': 'openai/gpt-x',
        'provider': 'OpenAI',
        'name': 'GPT X',
        'category': 'chat',
        'context_length': 128000,
        'capabilities': ['tools', 'vision'],
        'price_tier': 'standard',
        'aliases': ['besthubs/balanced'],
      },
      {
        'id': 'openai/embed-x',
        'provider': 'OpenAI',
        'name': 'Embed X',
        'category': 'embedding',
        'capabilities': ['embeddings'],
      },
    ],
    'keys': [
      {
        'id': 7,
        'name': 'Cursor',
        'key_prefix': 'bh-sk-abcd',
        'monthly_subquota_cny_cents': 5000,
        'used_cny_cents': 321,
        'remaining_cny_cents': 4679,
        'allowed_models': ['openai/gpt-x'],
        'enabled': true,
        'last_used_at': 1893456000,
      },
    ],
    'usage_summary': {
      'month_cost_cny_cents': 1234,
      'request_count': 42,
      'by_model': [
        {'model': 'openai/gpt-x', 'cost_cny_cents': 1234, 'request_count': 42},
      ],
      'by_key': {
        'Cursor': {'cost_cny_cents': 321, 'request_count': 9},
      },
    },
    'ai_base_url': 'https://ai.example.com/v1',
  };
}

class _FakeXboard extends Xboard {
  _FakeXboard(this.preset);

  final XboardState preset;

  @override
  XboardState build() => preset;

  @override
  Future<void> init() async {}

  @override
  Future<void> refreshAiOverview() async {}
}

void main() {
  group('ai models', () {
    test('overview parses entitlement, models, keys and usage', () {
      final overview = XboardAiOverview.fromJson(_overviewJson());
      expect(overview.hasEntitlement, isTrue);
      expect(overview.entitlement?.planName, 'AI标准版');
      expect(overview.entitlement?.totalCents, 10000);
      expect(overview.entitlement?.remainingCents, 8666);
      expect(overview.chatModels.single.id, 'openai/gpt-x');
      expect(overview.chatModels.single.matches('balanced'), isTrue);
      expect(overview.keys.single.keyPrefix, 'bh-sk-abcd');
      expect(overview.usageSummary.monthCostCents, 1234);
      expect(overview.usageSummary.byModel.single.label, 'openai/gpt-x');
      expect(overview.usageSummary.byKey.single.label, 'Cursor');
      expect(overview.aiBaseUrl, 'https://ai.example.com/v1');
    });

    test('missing entitlement and remaining are derived safely', () {
      final overview = XboardAiOverview.fromJson(
        _overviewJson(entitlement: false),
      );
      expect(overview.hasEntitlement, isFalse);
      final entitlement = XboardAiEntitlement.fromJson({
        'quota_cny_cents': 3000,
        'used_cny_cents': 500,
      });
      expect(entitlement.remainingCents, 2500);
      expect(entitlement.usedFraction, closeTo(500 / 3000, 0.0001));
    });

    test('created key accepts nested and flat shapes', () {
      final nested = XboardAiCreatedKey.fromJson({
        'key': {'id': 1, 'name': 'A', 'key_prefix': 'bh-sk-a'},
        'secret': 'bh-sk-secret-a',
      });
      expect(nested.key.id, 1);
      expect(nested.secret, 'bh-sk-secret-a');
      final flat = XboardAiCreatedKey.fromJson({
        'id': 2,
        'key_prefix': 'bh-sk-b',
        'secret': 'bh-sk-secret-b',
      });
      expect(flat.key.keyPrefix, 'bh-sk-b');
      expect(flat.secret, 'bh-sk-secret-b');
    });

    test('chat content reads OpenAI and plain shapes', () {
      expect(
        xboardAiChatContent({
          'choices': [
            {
              'message': {'content': 'hello'},
            },
          ],
        }),
        'hello',
      );
      expect(xboardAiChatContent({'content': 'plain'}), 'plain');
      expect(xboardAiChatContent(const {}), '');
    });

    test('amounts format as CNY yuan from cents', () {
      expect(formatCnyCents(0), '¥0.00');
      expect(formatCnyCents(8666), '¥86.66');
      expect(formatCnyCents(25000), '¥250.00');
    });

    test('plan product types classify vpn, ai and combo', () {
      final vpn = XboardPlan.fromJson({
        'id': 1,
        'name': 'VPN',
        'product_type': 'vpn',
        'transfer_enable': 100,
      });
      final ai = XboardPlan.fromJson({
        'id': 2,
        'name': 'AI',
        'product_type': 'ai',
        'ai_quota_cents': 3000,
        'ai_key_limit': 2,
      });
      final combo = XboardPlan.fromJson({
        'id': 3,
        'name': 'Combo',
        'ai_quota_cny_cents': 8000,
        'transfer_enable': 100,
      });
      expect(vpn.hasVpn, isTrue);
      expect(vpn.hasAi, isFalse);
      expect(ai.isAiOnly, isTrue);
      expect(ai.aiQuotaCents, 3000);
      expect(ai.aiKeyLimit, 2);
      expect(combo.isCombo, isTrue);
    });
  });

  group('ai api', () {
    test('overview, keys, usage and chat hit the panel paths', () async {
      final adapter = _Adapter({
        '/api/v1/user/ai/overview': _ok(_overviewJson()),
        '/api/v1/user/ai/keys': _ok({
          'key': {'id': 9, 'name': 'Cursor', 'key_prefix': 'bh-sk-new'},
          'secret': 'bh-sk-new-secret',
        }),
        '/api/v1/user/ai/keys/9/disable': _ok(true),
        '/api/v1/user/ai/keys/9/enable': _ok(true),
        '/api/v1/user/ai/keys/9/delete': _ok(true),
        '/api/v1/user/ai/usage': _ok({
          'month_cost_cny_cents': 100,
          'request_count': 2,
        }),
        '/api/v1/user/ai/chat': _ok({
          'choices': [
            {
              'message': {'content': 'pong'},
            },
          ],
        }),
      });
      final client = XboardApiClient(
        baseUrl: 'panel.example.com',
        dio: Dio()..httpClientAdapter = adapter,
        authData: 'Bearer token',
      );
      expect((await client.aiOverview()).hasEntitlement, isTrue);
      final created = await client.aiCreateKey(
        name: 'Cursor',
        monthlySubquotaCents: 5000,
      );
      expect(created.secret, 'bh-sk-new-secret');
      expect(adapter.requests.last.data, {
        'name': 'Cursor',
        'monthly_subquota_cny_cents': 5000,
      });
      await client.aiDisableKey(9);
      await client.aiEnableKey(9);
      await client.aiDeleteKey(9);
      expect((await client.aiUsage()).requestCount, 2);
      final reply = await client.aiChat(
        model: 'openai/gpt-x',
        messages: const [XboardAiChatMessage(role: 'user', content: 'ping')],
      );
      expect(reply, 'pong');
      expect(adapter.requests.last.data, {
        'model': 'openai/gpt-x',
        'messages': [
          {'role': 'user', 'content': 'ping'},
        ],
      });
      expect(
        adapter.requests.map((request) => request.uri.path),
        containsAll([
          '/api/v1/user/ai/overview',
          '/api/v1/user/ai/keys/9/disable',
          '/api/v1/user/ai/keys/9/enable',
          '/api/v1/user/ai/keys/9/delete',
          '/api/v1/user/ai/usage',
          '/api/v1/user/ai/chat',
        ]),
      );
    });

    test('chat accepts a bare OpenAI body without the envelope', () async {
      final adapter = _Adapter({
        '/api/v1/user/ai/chat': {
          'choices': [
            {
              'message': {'content': 'bare'},
            },
          ],
        },
      });
      final client = XboardApiClient(
        baseUrl: 'panel.example.com',
        dio: Dio()..httpClientAdapter = adapter,
      );
      expect(await client.aiChat(model: 'm', messages: const []), 'bare');
    });
  });

  group('ai view', () {
    Future<void> pumpAi(WidgetTester tester, XboardState state) async {
      tester.view.physicalSize = const Size(1200, 4800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final container = ProviderContainer(
        overrides: [xboardProvider.overrideWith(() => _FakeXboard(state))],
      );
      addTearDown(container.dispose);
      globalState.container = container;
      await tester.pumpWidget(
        UncontrolledProviderScope(
          container: container,
          child: const TestApp(locale: Locale('zh'), child: XboardAiView()),
        ),
      );
      await tester.pump();
    }

    testWidgets('signed out prompts to sign in first', (tester) async {
      await pumpAi(tester, const XboardState(initialized: true));
      expect(find.text('请先登录 BestHubs账号'), findsOneWidget);
      expect(find.text('前往账号页'), findsOneWidget);
    });

    testWidgets('no entitlement shows ai and combo plan entry', (tester) async {
      await pumpAi(
        tester,
        XboardState(
          authed: true,
          initialized: true,
          aiOverview: XboardAiOverview.fromJson(
            _overviewJson(entitlement: false),
          ),
        ),
      );
      expect(find.text('尚未开通AI套餐'), findsOneWidget);
      expect(find.text('查看AI与组合套餐'), findsOneWidget);
    });

    testWidgets('entitlement shows quota, model, key and usage', (
      tester,
    ) async {
      await pumpAi(
        tester,
        XboardState(
          authed: true,
          initialized: true,
          subscribe: const XboardSubscribe(
            upload: 10,
            download: 20,
            transferEnable: 1000,
          ),
          aiOverview: XboardAiOverview.fromJson(_overviewJson()),
        ),
      );
      expect(find.textContaining('¥86.66'), findsWidgets);
      expect(find.text('GPT X'), findsOneWidget);
      expect(find.text('Cursor'), findsWidgets);
      expect(find.text('本月用量'), findsOneWidget);
      expect(find.text('VPN流量'), findsOneWidget);
    });
  });

  test('one-click templates carry base url, key and model', () {
    expect(
      aiOneClickTemplates,
      containsAll([
        'Cherry Studio',
        'Cursor',
        'Cline',
        'Continue',
        'Dify',
        'OpenWebUI',
      ]),
    );
    for (final template in aiOneClickTemplates) {
      final config = aiOneClickConfig(
        template,
        baseUrl: 'https://aaa.getbesthubs.com/v1',
        apiKey: 'bh-sk-test',
        model: 'openai/gpt-x',
      );
      expect(
        config,
        contains('https://aaa.getbesthubs.com/v1'),
        reason: template,
      );
      expect(config, contains('bh-sk-test'), reason: template);
      expect(config, contains('openai/gpt-x'), reason: template);
    }
  });
}
