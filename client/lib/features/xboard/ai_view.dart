import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/enum/enum.dart';
import 'package:shtong/features/form/form.dart';
import 'package:shtong/features/quick_connect/scenario.dart';
import 'package:shtong/features/quick_connect/scene_model.dart';
import 'package:shtong/features/quick_connect/scene_verify.dart';
import 'package:shtong/features/quick_connect/state.dart';
import 'package:shtong/models/models.dart';
import 'package:shtong/providers/providers.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'models.dart';
import 'plans_view.dart';
import 'state.dart';

class XboardAiView extends ConsumerStatefulWidget {
  const XboardAiView({super.key});

  @override
  ConsumerState<XboardAiView> createState() => _XboardAiViewState();
}

class _XboardAiViewState extends ConsumerState<XboardAiView> {
  late final TextEditingController _searchController;
  late final TextEditingController _chatController;
  late final TextEditingController _keyNameController;
  late final TextEditingController _subquotaController;
  late final TextEditingController _keyExpiryController;
  final _messages = <XboardAiChatMessage>[];
  final _allowedModelIds = <String>{};
  var _tab = 0;
  String? _selectedModelId;
  String? _loadError;
  String? _chatError;
  String? _keyTestResult;
  XboardAiCreatedKey? _createdKey;
  var _sending = false;
  var _creating = false;
  var _testingKey = false;
  var _secretVisible = false;

  @override
  void initState() {
    super.initState();
    _searchController = TextEditingController();
    _chatController = TextEditingController();
    _keyNameController = TextEditingController();
    _subquotaController = TextEditingController();
    _keyExpiryController = TextEditingController();
    unawaited(_init());
  }

  @override
  void dispose() {
    _searchController.dispose();
    _chatController.dispose();
    _keyNameController.dispose();
    _subquotaController.dispose();
    _keyExpiryController.dispose();
    super.dispose();
  }

  Future<void> _init() async {
    await ref.read(xboardProvider.notifier).init();
    if (!mounted || !ref.read(xboardProvider).authed) return;
    await _refresh();
  }

  Future<void> _refresh() async {
    try {
      await ref.read(xboardProvider.notifier).refreshAiOverview();
      if (mounted) setState(() => _loadError = null);
    } catch (e) {
      if (mounted) {
        setState(
          () =>
              _loadError = userFacingErrorMessage(e, context.appLocalizations),
        );
      }
    }
  }

  String? _modelId(XboardAiOverview overview) {
    final models = overview.chatModels;
    if (models.isEmpty) return null;
    final scenePick = ref.read(sceneModelPickProvider);
    if (scenePick != null) {
      for (final model in models) {
        if (model.id == scenePick.modelId) return model.id;
      }
    }
    for (final model in models) {
      if (model.id == _selectedModelId) return model.id;
    }
    return models.first.id;
  }

  Future<void> _send(XboardAiOverview overview) async {
    final text = _chatController.text.trim();
    final model = _modelId(overview);
    if (text.isEmpty || model == null || _sending) return;
    if (overview.entitlement != null &&
        overview.entitlement!.remainingCents <= 0) {
      setState(() => _chatError = context.appLocalizations.aiQuotaExhausted);
      return;
    }
    final history = [
      ..._messages,
      XboardAiChatMessage(role: 'user', content: text),
    ];
    setState(() {
      _messages
        ..clear()
        ..addAll(history)
        ..add(const XboardAiChatMessage(role: 'assistant', content: ''));
      _chatController.clear();
      _chatError = null;
      _sending = true;
    });
    try {
      final stream = ref
          .read(xboardProvider.notifier)
          .aiChatStream(model: model, messages: history);
      var gotAny = false;
      await for (final delta in stream) {
        if (!mounted) return;
        gotAny = true;
        setState(() {
          final last = _messages.last;
          _messages[_messages.length - 1] = XboardAiChatMessage(
            role: 'assistant',
            content: last.content + delta,
          );
        });
      }
      if (!gotAny) {
        final reply = await ref
            .read(xboardProvider.notifier)
            .aiChat(model: model, messages: history);
        if (!mounted) return;
        setState(() {
          _messages[_messages.length - 1] = XboardAiChatMessage(
            role: 'assistant',
            content: reply,
          );
        });
      }
      unawaited(_refresh());
    } catch (e) {
      if (mounted) {
        setState(() {
          if (_messages.isNotEmpty &&
              _messages.last.role == 'assistant' &&
              _messages.last.content.isEmpty) {
            _messages.removeLast();
          }
          _chatError = userFacingErrorMessage(e, context.appLocalizations);
        });
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _createKey() async {
    final name = _keyNameController.text.trim();
    if (name.isEmpty || _creating) return;
    final subquota = parseAiKeySubquota(_subquotaController.text);
    final expiry = parseAiKeyExpiryDays(_keyExpiryController.text);
    if (subquota.invalid || expiry.invalid) {
      dialogs.showBanner(
        subquota.invalid
            ? context.appLocalizations.aiKeySubquotaInvalid
            : context.appLocalizations.aiKeyExpiryInvalid,
        level: BannerLevel.warning,
      );
      return;
    }
    final yuan = subquota.cents == null ? null : subquota.cents! / 100;
    final days = expiry.days;
    setState(() => _creating = true);
    try {
      final created = await ref
          .read(xboardProvider.notifier)
          .createAiKey(
            name: name,
            monthlySubquotaCents: yuan == null || yuan <= 0
                ? null
                : (yuan * 100).round(),
            allowedModels: _allowedModelIds.toList(),
            expiresAt: days == null || days <= 0
                ? null
                : DateTime.now()
                          .add(Duration(days: days))
                          .millisecondsSinceEpoch ~/
                      1000,
          );
      if (!mounted) return;
      setState(() {
        _createdKey = created;
        _keyTestResult = null;
        _keyNameController.clear();
        _subquotaController.clear();
        _keyExpiryController.clear();
        _allowedModelIds.clear();
      });
    } catch (e) {
      if (mounted) {
        await dialogs.showAlert(
          title: context.appLocalizations.tip,
          message: TextSpan(
            text: userFacingErrorMessage(e, context.appLocalizations),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _creating = false);
    }
  }

  /// Tests the just-created key against the panel model list: the list
  /// answers only to a valid key, so one call proves the key and the base
  /// URL. Only possible while the secret is still on screen.
  Future<void> _testKey(XboardAiOverview overview) async {
    final secret = _createdKey?.secret;
    if (secret == null || secret.isEmpty || _testingKey) return;
    setState(() {
      _testingKey = true;
      _keyTestResult = null;
    });
    try {
      final ok = await ref
          .read(xboardProvider.notifier)
          .testAiKey(baseUrl: overview.aiBaseUrl, secret: secret);
      if (!mounted) return;
      setState(
        () => _keyTestResult = ok
            ? context.appLocalizations.aiKeyTestOk
            : context.appLocalizations.aiKeyTestFailed,
      );
    } catch (e) {
      if (mounted) {
        setState(
          () => _keyTestResult = userFacingErrorMessage(
            e,
            context.appLocalizations,
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _testingKey = false);
    }
  }

  Future<void> _confirmDeleteKey(int id) async {
    final confirmed = await dialogs.showMessage(
      title: context.appLocalizations.aiKeyDelete,
      message: TextSpan(text: context.appLocalizations.aiKeyDeleteConfirm),
    );
    if (confirmed != true || !mounted) return;
    _keyAction(() => ref.read(xboardProvider.notifier).deleteAiKey(id));
  }

  void _keyAction(Future<void> Function() run) {
    unawaited(
      globalState.safeRun(
        run,
        silence: false,
        title: context.appLocalizations.aiConnectApps,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final l10n = context.appLocalizations;
    return Scaffold(
      title: l10n.navSelectModel,
      iconActions: [
        if (state.authed)
          IconButtonData(
            glyph: AppGlyphs.refresh,
            tooltip: l10n.xboardRefresh,
            isLoading: state.busy,
            onPressed: () => unawaited(_refresh()),
          ),
      ],
      body: NullStatusSwitcher(
        isLoading: !state.initialized,
        child: !state.authed ? _loginFirst(context) : _content(context, state),
      ),
    );
  }

  Widget _loginFirst(BuildContext context) {
    final l10n = context.appLocalizations;
    return ListView(
      padding: context.listInsets.page().copyWith(
        top: context.sectionsTopPadding,
        bottom: 20 + context.bottomInset,
      ),
      children: [
        generateSection(
          title: l10n.navSelectModel,
          items: [
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.sparkle),
              title: Text(l10n.aiLoginFirst),
              subtitle: Text(l10n.aiLoginFirstDesc),
            ),
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.account),
              title: Text(l10n.aiGoAccount),
              onPressed: () {
                ref
                    .read(currentPageLabelProvider.notifier)
                    .toPage(PageLabel.userCenter);
              },
            ),
          ],
        ),
      ],
    );
  }

  Widget _content(BuildContext context, XboardState state) {
    final l10n = context.appLocalizations;
    final overview = state.aiOverview;
    return ListView(
      padding: context.listInsets.page().copyWith(
        top: context.sectionsTopPadding,
        bottom: 20 + context.bottomInset,
      ),
      children: [
        if (_loadError != null)
          generateSection(
            items: [
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.warning),
                title: Text(l10n.aiLoadFailed),
                subtitle: Text(_loadError!),
                onPressed: () => unawaited(_refresh()),
              ),
            ],
          ),
        if (overview == null && _loadError == null)
          generateSection(
            items: [DecorationListItem(title: Text(l10n.aiModels))],
          ),
        if (overview != null) ...[
          _quotaSection(context, state, overview),
          _tabs(context),
          ...switch (_tab) {
            0 => [
              _sceneSection(context, overview),
              ..._modelSections(context, overview),
              _chatSection(context, overview),
            ],
            1 => [
              _keysSection(context, overview),
              _usageSection(context, overview),
            ],
            _ => [_oneClickSection(context, overview)],
          },
        ],
      ],
    );
  }

  Widget _tabs(BuildContext context) {
    final l10n = context.appLocalizations;
    final descriptions = [
      l10n.aiTabModelsDesc,
      l10n.aiTabAppsDesc,
      l10n.aiTabOneClickDesc,
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: EdgeInsets.fromLTRB(
            context.listInsets.margin,
            8,
            context.listInsets.margin,
            8,
          ),
          child: SegmentedControl<int>(
            size: TonalButtonSize.section,
            stretches: true,
            segments: [
              (0, l10n.aiSectionModelSelect),
              (1, l10n.aiSectionModelApps),
              (2, l10n.aiSectionOneClick),
            ],
            value: _tab,
            onChanged: (tab) => setState(() => _tab = tab),
          ),
        ),
        Padding(
          padding: EdgeInsets.fromLTRB(
            context.listInsets.margin,
            0,
            context.listInsets.margin,
            4,
          ),
          child: Text(
            descriptions[_tab],
            style: AppTextStyle.footnote
                .of(context)
                .copyWith(color: context.colorScheme.onSurfaceVariant),
          ),
        ),
      ],
    );
  }

  Widget _oneClickSection(BuildContext context, XboardAiOverview overview) {
    final l10n = context.appLocalizations;
    final model = _modelId(overview) ?? '';
    final apiKey = _createdKey?.secret;
    return generateSection(
      title: l10n.aiSectionOneClick,
      items: [
        DecorationListItem(
          leading: const GlyphIcon(AppGlyphs.info),
          title: Text(l10n.aiOneClickDesc),
          subtitle: Text(
            '${l10n.aiBaseUrl}: ${overview.aiBaseUrl}\n'
            '${l10n.aiDefaultModel}: $model',
          ),
        ),
        if (apiKey == null)
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.warning),
            title: Text(l10n.aiOneClickNoKey),
          ),
        for (final template in aiOneClickTemplates)
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.copy),
            title: Text(template),
            trailing: Text(l10n.aiCopyConfig),
            onPressed: () {
              if (apiKey == null) {
                dialogs.showBanner(
                  l10n.aiOneClickNoKey,
                  level: BannerLevel.warning,
                );
                return;
              }
              unawaited(
                dialogs.copy(
                  aiOneClickConfig(
                    template,
                    baseUrl: overview.aiBaseUrl,
                    apiKey: apiKey,
                    model: model,
                  ),
                ),
              );
            },
          ),
      ],
    );
  }

  Widget _quotaSection(
    BuildContext context,
    XboardState state,
    XboardAiOverview overview,
  ) {
    final l10n = context.appLocalizations;
    final entitlement = overview.entitlement;
    final subscribe = state.subscribe;
    return generateSection(
      title: l10n.aiQuota,
      items: [
        if (subscribe != null && subscribe.transferEnable > 0)
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.vpn),
            title: Text(l10n.aiVpnTraffic),
            subtitle: SubscriptionInfoView(
              subscriptionInfo: subscribe.subscriptionInfo,
            ),
          ),
        if (entitlement == null) ...[
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.sparkle),
            title: Text(l10n.aiNoEntitlement),
            subtitle: Text(l10n.aiNoEntitlementDesc),
          ),
          ListItem.open(
            leading: const GlyphIcon(AppGlyphs.sparkle),
            title: Text(l10n.aiViewPlans),
            widget: const XboardPlansView(aiOnly: true),
          ),
        ] else ...[
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.sparkle),
            title: Text(
              entitlement.planName.isEmpty
                  ? l10n.aiQuota
                  : entitlement.planName,
            ),
            subtitle: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${l10n.aiRemaining} '
                  '${formatCnyCents(entitlement.remainingCents)}'
                  ' / ${formatCnyCents(entitlement.totalCents)}',
                ),
                const SizedBox(height: 4),
                LinearProgressIndicator(
                  minHeight: 4,
                  value: entitlement.usedFraction,
                  backgroundColor: context.colorScheme.primary.opacity15,
                ),
              ],
            ),
          ),
          DecorationListItem(
            title: Text(l10n.aiUsed),
            trailing: Text(formatCnyCents(entitlement.usedCents)),
          ),
          if (entitlement.reservedCents > 0)
            DecorationListItem(
              title: Text(l10n.aiReserved),
              trailing: Text(formatCnyCents(entitlement.reservedCents)),
            ),
          if (entitlement.extraQuotaCents > 0)
            DecorationListItem(
              title: Text(l10n.aiExtraQuota),
              trailing: Text(formatCnyCents(entitlement.extraQuotaCents)),
            ),
          if (entitlement.keyLimit > 0)
            DecorationListItem(
              title: Text(l10n.aiKeyLimit),
              trailing: Text(
                '${overview.keys.length} / ${entitlement.keyLimit}',
              ),
            ),
          if (entitlement.concurrency > 0)
            DecorationListItem(
              title: Text(l10n.aiConcurrency),
              trailing: Text(entitlement.concurrency.toString()),
            ),
          if (entitlement.expireDate != null)
            DecorationListItem(
              title: Text(l10n.aiExpires),
              trailing: Text(entitlement.expireDate!.show),
            ),
          if (entitlement.quotaWarningLevel() case final level when level > 0)
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.warning),
              title: Text(switch (level) {
                100 => l10n.aiQuotaExhausted,
                95 => l10n.aiQuotaWarning95,
                _ => l10n.aiQuotaWarning80,
              }),
            ),
          ListItem.open(
            leading: const GlyphIcon(AppGlyphs.sparkle),
            title: Text(l10n.aiBuyOverage),
            widget: const XboardPlansView(aiOnly: true),
          ),
        ],
      ],
    );
  }

  Widget _sceneSection(BuildContext context, XboardAiOverview overview) {
    final l10n = context.appLocalizations;
    final scenario = ref.watch(overseasScenarioProvider);
    final app = ref.watch(aiAppProvider);
    final task = ref.watch(aiTaskProvider);
    final pick = ref.watch(sceneModelPickProvider);
    final group = scenarioGroupFor(
      ref.watch(groupsProvider),
      scenario,
      app: app,
    );
    final nodeName = group?.getCurrentSelectedName(
      ref.watch(selectedMapProvider)[group.name] ?? '',
    );
    final verifiedAt = nodeName == null || nodeName.isEmpty
        ? null
        : ref.watch(sceneVerifyProvider).verifiedAtFor(nodeName);
    final modelId = _modelId(overview);
    String? modelName;
    for (final model in overview.chatModels) {
      if (model.id == modelId) modelName = model.name;
    }
    return generateSection(
      title: l10n.sceneSummary,
      items: [
        DecorationListItem(
          leading: const GlyphIcon(AppGlyphs.sparkle),
          title: Text(_sceneDisplayName(scenario, app, task)),
          subtitle: Text(
            [
              if (nodeName != null && nodeName.isNotEmpty)
                '${l10n.sceneSummaryNode}：$nodeName',
              if (modelName != null) '${l10n.sceneSummaryModel}：$modelName',
              if (pick != null) _sceneModelReasonText(pick.reason),
              if (verifiedAt != null)
                sceneVerificationExpired(verifiedAt)
                    ? l10n.sceneVerifiedExpired
                    : l10n.sceneVerifiedAt(showHourMinute(verifiedAt)),
            ].join(' · '),
          ),
        ),
        if (pick?.manual ?? false)
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.info),
            title: Text(l10n.sceneManualOverride),
          ),
        DecorationListItem(
          leading: const GlyphIcon(AppGlyphs.refresh),
          title: Text(l10n.sceneReapply),
          onPressed: () => _reapplySceneModel(overview, scenario),
        ),
      ],
    );
  }

  void _reapplySceneModel(
    XboardAiOverview overview,
    OverseasScenario scenario,
  ) {
    final pick = pickSceneModel(
      models: overview.chatModels,
      scenario: scenario,
      app: ref.read(aiAppProvider),
      task: ref.read(aiTaskProvider),
      sceneModels: overview.sceneModels,
    );
    if (pick == null) return;
    ref.read(sceneModelPickProvider.notifier).apply(pick);
    var modelName = pick.modelId;
    for (final model in overview.chatModels) {
      if (model.id == pick.modelId) modelName = model.name;
    }
    dialogs.showBanner(context.appLocalizations.sceneModelPicked(modelName));
    setState(() {});
  }

  String _scenarioLabel(OverseasScenario scenario) {
    final l10n = context.appLocalizations;
    return switch (scenario) {
      OverseasScenario.general => l10n.overseasScenarioGeneral,
      OverseasScenario.streaming => l10n.overseasScenarioStreaming,
      OverseasScenario.social => l10n.overseasScenarioSocial,
      OverseasScenario.work => l10n.overseasScenarioWork,
      OverseasScenario.ai => l10n.overseasScenarioAi,
    };
  }

  String _sceneDisplayName(OverseasScenario scenario, AiApp app, AiTask task) {
    if (scenario != OverseasScenario.ai) return _scenarioLabel(scenario);
    final appLabel = switch (app) {
      AiApp.general => context.appLocalizations.aiAppGeneral,
      AiApp.chatgpt => 'ChatGPT',
      AiApp.claude => 'Claude',
      AiApp.muse => 'Muse',
      AiApp.gemini => 'Gemini',
    };
    final parts = [_scenarioLabel(scenario), appLabel];
    if (task != AiTask.none) {
      final l10n = context.appLocalizations;
      parts.add(switch (task) {
        AiTask.none => l10n.aiTaskDefault,
        AiTask.chat => l10n.aiTaskChat,
        AiTask.coding => l10n.aiTaskCoding,
        AiTask.translate => l10n.aiTaskTranslate,
        AiTask.longform => l10n.aiTaskLongform,
        AiTask.writing => l10n.aiTaskWriting,
        AiTask.review => l10n.aiTaskReview,
      });
    }
    return parts.join(' · ');
  }

  String _sceneModelReasonText(SceneModelReason reason) {
    final l10n = context.appLocalizations;
    return switch (reason) {
      SceneModelReason.mapping => l10n.sceneReasonMapping,
      SceneModelReason.task => l10n.sceneReasonTask,
      SceneModelReason.provider => l10n.sceneReasonProvider,
      SceneModelReason.cheapest => l10n.sceneReasonCheapest,
      SceneModelReason.first => l10n.sceneReasonDefault,
    };
  }

  List<Widget> _modelSections(BuildContext context, XboardAiOverview overview) {
    final l10n = context.appLocalizations;
    final query = _searchController.text;
    final models = [
      for (final model in overview.chatModels)
        if (model.matches(query)) model,
    ];
    final selected = _modelId(overview);
    final providers = <String, List<XboardAiModel>>{};
    for (final model in models) {
      providers.putIfAbsent(model.provider, () => []).add(model);
    }
    return [
      generateSection(
        title: l10n.aiModel,
        items: [
          FormRow(
            title: l10n.aiModelSearch,
            trailing: FormRowTextField(
              controller: _searchController,
              hintText: l10n.aiModelSearch,
              autocorrect: false,
              onChanged: (_) => setState(() {}),
            ),
          ),
          if (models.isEmpty)
            DecorationListItem(title: Text(l10n.aiModelsEmpty)),
        ],
      ),
      for (final entry in providers.entries)
        generateSection(
          title: entry.key.isEmpty ? l10n.aiModel : entry.key,
          items: [
            for (final model in entry.value)
              DecorationListItem(
                leading: GlyphIcon(
                  model.id == selected
                      ? AppGlyphs.checkCircle
                      : AppGlyphs.sparkle,
                ),
                title: Text(model.name),
                subtitle: Text(
                  [
                    model.id,
                    if (model.aliases.isNotEmpty)
                      '${l10n.aiModelAliases}${model.aliases.map(aliasLabel).join('、')}',
                    if (model.priceTier.isNotEmpty) model.priceTier,
                    if (model.contextLength > 0)
                      '${l10n.aiContextLength} ${model.contextLength}',
                    ...model.capabilities,
                  ].join(' · '),
                ),
                onPressed: () {
                  ref
                      .read(sceneModelPickProvider.notifier)
                      .markManual(model.id);
                  setState(() => _selectedModelId = model.id);
                  unawaited(_showModelDetail(model, overview));
                },
              ),
          ],
        ),
    ];
  }

  /// The directory order the panel returns is the ranking: the overview
  /// lists models by the backend `sort`, so the index in [XboardAiOverview]
  /// chat models is the model's place in the directory.
  String _modelDetailText(XboardAiModel model, XboardAiOverview overview) {
    final l10n = context.appLocalizations;
    final chatModels = overview.chatModels;
    final rank = chatModels.indexWhere((item) => item.id == model.id) + 1;
    final lines = <String>[
      '${l10n.aiModelDetailModel}: ${model.name} (${model.id})',
      '${l10n.aiModelDetailProvider}: ${model.provider}',
      if (model.aliases.isNotEmpty)
        '${l10n.aiModelAliases}${model.aliases.map(aliasLabel).join('、')}',
      '${l10n.aiModelDetailRank}: $rank / ${chatModels.length}',
      '${l10n.aiModelDetailTier}: ${model.priceTier.isEmpty ? l10n.aiModelDetailNoPrice : model.priceTier}',
      '${l10n.aiModelDetailPrice}: ${_modelPriceText(model)}',
      if (model.contextLength > 0)
        '${l10n.aiModelDetailContext}: ${model.contextLength}',
      if (model.capabilities.isNotEmpty)
        '${l10n.aiModelDetailCapabilities}: ${model.capabilities.join(' · ')}',
      '',
      '${l10n.aiModelDetailUsage}:',
      '1. ${l10n.aiModelDetailUseChat}',
      '2. ${l10n.aiModelDetailUseApps}',
      '${l10n.aiBaseUrl}: ${overview.aiBaseUrl}',
      '${l10n.aiModel}: ${model.id}',
      '3. ${l10n.aiModelDetailUseOneClick}',
    ];
    return lines.join('\n');
  }

  String _modelPriceText(XboardAiModel model) {
    final l10n = context.appLocalizations;
    final prompt = model.promptPrice;
    final completion = model.completionPrice;
    if (prompt == null && completion == null) {
      return l10n.aiModelDetailNoPrice;
    }
    if ((prompt ?? 0) <= 0 && (completion ?? 0) <= 0) {
      return l10n.aiModelDetailFree;
    }
    String perMillion(double? price) {
      if (price == null) return '-';
      return '\$${(price * 1000000).toStringAsFixed(2)}';
    }

    return '${l10n.aiModelDetailInput} ${perMillion(prompt)} '
        '${l10n.aiModelDetailPerMillion}, '
        '${l10n.aiModelDetailOutput} ${perMillion(completion)} '
        '${l10n.aiModelDetailPerMillion} '
        '(${l10n.aiModelDetailUpstreamPrice})';
  }

  Future<void> _showModelDetail(
    XboardAiModel model,
    XboardAiOverview overview,
  ) async {
    final detail = _modelDetailText(model, overview);
    final l10n = context.appLocalizations;
    await dialogs.showCommonDialog<void>(
      child: Builder(
        builder: (context) {
          return AlertDialog(
            title: model.name,
            actions: [
              TextButton(
                onPressed: () => unawaited(dialogs.copy(detail)),
                child: Text(l10n.aiModelDetailCopy),
              ),
              TextButton(
                onPressed: () => Navigator.of(context).pop(),
                child: Text(l10n.close),
              ),
            ],
            child: GestureDetector(
              onTap: () => unawaited(dialogs.copy(detail)),
              child: SelectableText.rich(
                TextSpan(text: detail),
                style: const TextStyle(overflow: TextOverflow.visible),
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _chatSection(BuildContext context, XboardAiOverview overview) {
    final l10n = context.appLocalizations;
    final quotaLeft =
        overview.entitlement == null ||
        overview.entitlement!.remainingCents > 0;
    final canChat =
        overview.hasEntitlement &&
        quotaLeft &&
        _modelId(overview) != null &&
        !_sending;
    return generateSection(
      title: l10n.aiChat,
      items: [
        if (_messages.isEmpty)
          DecorationListItem(title: Text(l10n.aiChatEmpty)),
        for (final message in _messages)
          DecorationListItem(
            leading: GlyphIcon(
              message.role == 'user' ? AppGlyphs.account : AppGlyphs.sparkle,
            ),
            title: Text(
              message.role == 'user' ? l10n.aiChatYou : l10n.aiChatAssistant,
            ),
            subtitle: Text(message.content),
          ),
        if (_chatError != null)
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.warning),
            title: Text(l10n.aiChatFailed),
            subtitle: Text(_chatError!),
          ),
        FormRow(
          title: l10n.aiChat,
          trailing: FormRowTextField(
            controller: _chatController,
            hintText: l10n.aiChatHint,
            keyboardType: TextInputType.multiline,
            textInputAction: TextInputAction.send,
            onFieldSubmitted: (_) {
              if (canChat) {
                unawaited(_send(overview));
              } else if (!quotaLeft) {
                setState(() => _chatError = l10n.aiQuotaExhausted);
              }
            },
          ),
        ),
        DecorationListItem(
          leading: const GlyphIcon(AppGlyphs.send),
          title: Text(l10n.aiChatSend),
          onPressed: canChat ? () => unawaited(_send(overview)) : null,
        ),
      ],
    );
  }

  Widget _keysSection(BuildContext context, XboardAiOverview overview) {
    final l10n = context.appLocalizations;
    final created = _createdKey;
    final model = _modelId(overview) ?? '';
    final config = created == null
        ? ''
        : '${l10n.aiBaseUrl}: ${overview.aiBaseUrl}\n'
              '${l10n.aiApiKey}: ${created.secret}\n'
              '${l10n.aiModel}: $model';
    return generateSection(
      title: l10n.aiConnectApps,
      items: [
        FormRow(
          title: l10n.aiKeyName,
          trailing: FormRowTextField(
            controller: _keyNameController,
            hintText: l10n.aiKeyNameHint,
            autocorrect: false,
          ),
        ),
        FormRow(
          title: l10n.aiKeySubquota,
          trailing: FormRowTextField(
            controller: _subquotaController,
            hintText: l10n.optional,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            inputFormatters: [
              FilteringTextInputFormatter.allow(RegExp(r'[0-9.]')),
            ],
          ),
        ),
        FormRow(
          title: l10n.aiKeyExpiresDays,
          trailing: FormRowTextField(
            controller: _keyExpiryController,
            hintText: l10n.optional,
            keyboardType: const TextInputType.numberWithOptions(),
            inputFormatters: [
              FilteringTextInputFormatter.allow(RegExp(r'[0-9]')),
            ],
          ),
        ),
        DecorationListItem(
          title: Text(l10n.aiKeyAllowedModels),
          subtitle: Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              for (final model in overview.chatModels)
                TonalButton(
                  size: TonalButtonSize.bar,
                  glyph: _allowedModelIds.contains(model.id)
                      ? AppGlyphs.checkCircle
                      : null,
                  label: model.name,
                  onPressed: () => setState(() {
                    if (_allowedModelIds.contains(model.id)) {
                      _allowedModelIds.remove(model.id);
                    } else {
                      _allowedModelIds.add(model.id);
                    }
                  }),
                ),
            ],
          ),
        ),
        DecorationListItem(
          leading: const GlyphIcon(AppGlyphs.add),
          title: Text(l10n.aiNewKey),
          onPressed: overview.hasEntitlement && !_creating
              ? () => unawaited(_createKey())
              : null,
        ),
        if (created != null) ...[
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.warning),
            title: Text(l10n.aiKeyCreatedOnce),
          ),
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.status),
            title: Text(l10n.aiKeyTest),
            subtitle: _keyTestResult == null ? null : Text(_keyTestResult!),
            onPressed: _testingKey ? null : () => unawaited(_testKey(overview)),
          ),
          DecorationListItem(
            title: Text(l10n.aiBaseUrl),
            subtitle: Text(overview.aiBaseUrl),
            trailing: Text(l10n.aiCopied),
            onPressed: () => unawaited(dialogs.copy(overview.aiBaseUrl)),
          ),
          DecorationListItem(
            title: Text(l10n.aiApiKey),
            subtitle: Text(_secretVisible ? created.secret : '••••••••'),
            trailing: Text(l10n.aiCopied),
            onPressed: () => unawaited(dialogs.copy(created.secret)),
          ),
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.eye),
            title: Text(
              _secretVisible ? l10n.aiKeyHideSecret : l10n.aiKeyShowSecret,
            ),
            onPressed: () => setState(() => _secretVisible = !_secretVisible),
          ),
          DecorationListItem(
            title: Text(l10n.aiModel),
            subtitle: Text(model),
            trailing: Text(l10n.aiCopied),
            onPressed: () => unawaited(dialogs.copy(model)),
          ),
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.copy),
            title: Text(l10n.aiCopyConfig),
            onPressed: () => unawaited(dialogs.copy(config)),
          ),
        ],
        if (overview.keys.isEmpty)
          DecorationListItem(title: Text(l10n.aiKeysEmpty)),
        for (final key in overview.keys) ...[
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.key),
            title: Text(key.name.isEmpty ? key.keyPrefix : key.name),
            subtitle: Text(
              [
                if (key.keyPrefix.isNotEmpty) key.keyPrefix,
                key.enabled ? l10n.aiKeyEnabled : l10n.aiKeyDisabled,
                '${l10n.aiUsed} ${formatCnyCents(key.usedCents)}',
                if (key.monthlySubquotaCents != null)
                  '/ ${formatCnyCents(key.monthlySubquotaCents!)}',
                if (key.allowedModels.isNotEmpty)
                  '${l10n.aiKeyAllowedModelsShort}${key.allowedModels.join('、')}',
                if (key.expiresAt > 0)
                  '${l10n.aiExpires} ${DateTime.fromMillisecondsSinceEpoch(key.expiresAt * 1000).show}',
                if (key.lastUsedAt > 0)
                  '${l10n.aiKeyLastUsed} ${DateTime.fromMillisecondsSinceEpoch(key.lastUsedAt * 1000).show}',
              ].join(' · '),
            ),
            trailing: Text(key.enabled ? l10n.aiKeyDisable : l10n.aiKeyEnable),
            onPressed: () => _keyAction(
              () => ref
                  .read(xboardProvider.notifier)
                  .setAiKeyEnabled(key.id, !key.enabled),
            ),
          ),
          DecorationListItem(
            leading: const GlyphIcon(AppGlyphs.delete),
            title: Text('${l10n.aiKeyDelete} ${key.name}'),
            onPressed: () => unawaited(_confirmDeleteKey(key.id)),
          ),
        ],
      ],
    );
  }

  Widget _usageSection(BuildContext context, XboardAiOverview overview) {
    final l10n = context.appLocalizations;
    final usage = overview.usageSummary;
    return generateSection(
      title: l10n.aiUsage,
      items: [
        DecorationListItem(
          title: Text(l10n.aiUsageCost),
          trailing: Text(formatCnyCents(usage.monthCostCents)),
        ),
        DecorationListItem(
          title: Text(l10n.aiUsageRequests),
          trailing: Text(usage.requestCount.toString()),
        ),
        for (final bucket in usage.byModel)
          DecorationListItem(
            title: Text('${l10n.aiUsageByModel} · ${bucket.label}'),
            trailing: Text(formatCnyCents(bucket.costCents)),
          ),
        for (final bucket in usage.byKey)
          DecorationListItem(
            title: Text('${l10n.aiUsageByKey} · ${bucket.label}'),
            trailing: Text(formatCnyCents(bucket.costCents)),
          ),
      ],
    );
  }
}

/// Sub-quota input: blank means unlimited, anything else must be a
/// positive amount; garbage is an error, never silently unlimited.
({int? cents, bool invalid}) parseAiKeySubquota(String raw) {
  final text = raw.trim();
  if (text.isEmpty) return (cents: null, invalid: false);
  final yuan = double.tryParse(text);
  if (yuan == null || !yuan.isFinite || yuan <= 0) {
    return (cents: null, invalid: true);
  }
  return (cents: (yuan * 100).round(), invalid: false);
}

/// Expiry input: blank means no expiry, otherwise 1..3650 days.
({int? days, bool invalid}) parseAiKeyExpiryDays(String raw) {
  final text = raw.trim();
  if (text.isEmpty) return (days: null, invalid: false);
  final days = int.tryParse(text);
  if (days == null || days <= 0 || days > 3650) {
    return (days: null, invalid: true);
  }
  return (days: days, invalid: false);
}

const aiOneClickTemplates = [
  'Cherry Studio',
  'Cursor',
  'Cline',
  'Continue',
  'Dify',
  'OpenWebUI',
  'OpenAI Compatible / Env',
];

String aiOneClickConfig(
  String template, {
  required String baseUrl,
  required String apiKey,
  required String model,
}) {
  return switch (template) {
    'Cherry Studio' =>
      '{\n'
          '  "name": "BestHubs",\n'
          '  "type": "openai",\n'
          '  "apiKey": "$apiKey",\n'
          '  "apiHost": "$baseUrl",\n'
          '  "models": ["$model"]\n'
          '}',
    'Cursor' =>
      'OpenAI API Key: $apiKey\n'
          'Override OpenAI Base URL: $baseUrl\n'
          'Model: $model',
    'Cline' =>
      'API Provider: OpenAI Compatible\n'
          'Base URL: $baseUrl\n'
          'API Key: $apiKey\n'
          'Model ID: $model',
    'Continue' =>
      'models:\n'
          '  - name: BestHubs\n'
          '    provider: openai\n'
          '    model: $model\n'
          '    apiBase: $baseUrl\n'
          '    apiKey: $apiKey',
    'Dify' =>
      'Provider: OpenAI-API-compatible\n'
          'API Key: $apiKey\n'
          'API endpoint URL: $baseUrl\n'
          'Model name: $model',
    'OpenWebUI' =>
      'OPENAI_API_BASE_URL=$baseUrl\n'
          'OPENAI_API_KEY=$apiKey\n'
          'Model: $model',
    _ =>
      'OPENAI_BASE_URL=$baseUrl\n'
          'OPENAI_API_KEY=$apiKey\n'
          'OPENAI_MODEL=$model',
  };
}
