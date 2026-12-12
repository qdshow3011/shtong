import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/features/form/form.dart';
import 'package:shtong/l10n/l10n.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'package:shtong/features/quick_connect/logic.dart';

import 'ai_view.dart';
import 'balance_view.dart';
import 'api_client.dart';
import 'devices_view.dart';
import 'invite_view.dart';
import 'models.dart';
import 'nodes_view.dart';
import 'orders_view.dart';
import 'plans_view.dart';
import 'state.dart';
import 'tickets_view.dart';

class XboardView extends ConsumerStatefulWidget {
  const XboardView({super.key});

  @override
  ConsumerState<XboardView> createState() => _XboardViewState();
}

class _XboardViewState extends ConsumerState<XboardView> {
  @override
  void initState() {
    super.initState();
    unawaited(ref.read(xboardProvider.notifier).init());
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final appLocalizations = context.appLocalizations;
    return Scaffold(
      title: appLocalizations.navUserCenter,
      body: NullStatusSwitcher(
        isLoading: !state.initialized,
        child: state.authed
            ? _XboardAccountView(state: state)
            : _XboardAuthView(baseUrl: state.baseUrl),
      ),
    );
  }
}

class _XboardAccountView extends ConsumerWidget {
  const _XboardAccountView({required this.state});

  final XboardState state;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final appLocalizations = context.appLocalizations;
    final subscribe = state.subscribe;
    final userInfo = state.userInfo;
    final notifier = ref.read(xboardProvider.notifier);
    return ListView(
      padding: context.listInsets.page().copyWith(
        top: context.sectionsTopPadding,
        bottom: 20 + context.bottomInset,
      ),
      children: [
        generateSection(
          title: appLocalizations.xboardAccount,
          items: [
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.account),
              title: Text(appLocalizations.xboardLoggedInAs(state.email)),
              subtitle: subscribe?.plan == null
                  ? Text(appLocalizations.xboardNoPlan)
                  : Text(subscribe!.plan!.name),
            ),
            if (state.balanceInfo != null || userInfo != null)
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.addCircle),
                title: Text(appLocalizations.xboardRecharge),
                subtitle: Text(appLocalizations.xboardBalance),
                trailing: Text(
                  formatCents(state.balanceInfo?.balance ?? userInfo!.balance),
                ),
                onPressed: () {
                  BaseNavigator.push(context, const XboardBalanceView());
                },
              ),
            if (userInfo != null && userInfo.commissionBalance > 0)
              DecorationListItem(
                title: Text(appLocalizations.xboardCommissionBalance),
                trailing: Text(formatCents(userInfo.commissionBalance)),
              ),
            if (subscribe != null)
              DecorationListItem(
                title: Text(appLocalizations.xboardTraffic),
                subtitle: SubscriptionInfoView(
                  subscriptionInfo: subscribe.subscriptionInfo,
                ),
              ),
            if (state.aiOverview?.entitlement case final entitlement?)
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.sparkle),
                title: Text(appLocalizations.aiQuota),
                subtitle: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '${appLocalizations.aiRemaining} '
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
            if (subscribe != null && subscribe.resetDay > 0)
              DecorationListItem(
                title: Text(appLocalizations.xboardTraffic),
                subtitle: Text(
                  appLocalizations.xboardResetDay(
                    subscribe.resetDay.toString(),
                  ),
                ),
              ),
            if (subscribe?.deviceLimit != null)
              DecorationListItem(
                title: Text(appLocalizations.xboardDeviceLimit),
                trailing: Text(subscribe!.deviceLimit.toString()),
              ),
            if (subscribe?.speedLimit != null)
              DecorationListItem(
                title: Text(appLocalizations.xboardSpeedLimit),
                trailing: Text('${subscribe!.speedLimit} Mbps'),
              ),
            if (subscribe?.expireDate != null)
              DecorationListItem(
                title: Text(appLocalizations.expireTime),
                trailing: Text(subscribe!.expireDate!.show),
              ),
          ],
        ),
        generateSection(
          title: appLocalizations.xboardVpnUsage,
          items: [
            if (state.vpnUsage case final usage?) ...[
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.status),
                title: Text(appLocalizations.xboardVpnUsageCycle),
                subtitle: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      usage.unlimited
                          ? '${formatBytes(usage.cycleUsed)} (${appLocalizations.xboardVpnUsageUnlimited})'
                          : '${formatBytes(usage.cycleUsed)} / ${formatBytes(usage.quota!)}',
                    ),
                    if (usage.usedFraction case final fraction?) ...[
                      const SizedBox(height: 4),
                      LinearProgressIndicator(
                        minHeight: 4,
                        value: fraction,
                        backgroundColor: context.colorScheme.primary.opacity15,
                      ),
                    ],
                  ],
                ),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardVpnUsageToday),
                trailing: Text(formatBytes(usage.today)),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardVpnUsageMonth),
                trailing: Text(formatBytes(usage.month)),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardVpnUsageRemaining),
                trailing: Text(
                  usage.unlimited
                      ? appLocalizations.xboardVpnUsageUnlimited
                      : formatBytes(usage.remaining ?? 0),
                ),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardVpnUsageDaily),
              ),
              for (final day in usage.daily.reversed)
                DecorationListItem(
                  title: Text(day.date),
                  trailing: Text(
                    day.hasSplit
                        ? '↑ ${formatBytes(day.upload ?? 0)}  '
                              '↓ ${formatBytes(day.download ?? 0)}'
                        : formatBytes(day.total),
                  ),
                ),
            ] else if (state.vpnUsageError != null)
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.warning),
                title: Text(appLocalizations.xboardVpnUsageLoadFailed),
                subtitle: Text(state.vpnUsageError!),
              )
            else
              DecorationListItem(title: Text(appLocalizations.loading)),
            if (state.vpnUsageByNode case final byNode?) ...[
              DecorationListItem(
                title: Text(appLocalizations.xboardVpnUsageByNode),
              ),
              for (final node in byNode.nodes.where((item) => item.hasData))
                DecorationListItem(
                  title: Text(node.name),
                  trailing: Text(
                    '↑ ${formatBytes(node.upload)}  ↓ ${formatBytes(node.download)}',
                  ),
                ),
              if (byNode.reportedNodes == 0)
                DecorationListItem(
                  title: Text(appLocalizations.xboardVpnUsageNoNodeData),
                ),
            ] else if (state.vpnUsageByNodeError != null)
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.warning),
                title: Text(appLocalizations.xboardVpnUsageLoadFailed),
                subtitle: Text(state.vpnUsageByNodeError!),
              ),
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.refresh),
              title: Text(appLocalizations.syncNow),
              onPressed: () {
                unawaited(
                  globalState.safeRun(
                    () => notifier.refreshVpnUsage(),
                    silence: false,
                    title: appLocalizations.xboardVpnUsage,
                  ),
                );
              },
            ),
          ],
        ),
        generateSection(
          items: [
            if (_healthText(context, state) case final health?)
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.warning),
                title: Text(health),
                subtitle: Text(appLocalizations.nodeRateTrafficHint),
              ),
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.refresh),
              title: Text(appLocalizations.syncNow),
              subtitle: Text(
                state.busy
                    ? appLocalizations.syncingAccount
                    : state.syncError != null
                    ? appLocalizations.syncFailedRetry
                    : state.lastSyncAt == null
                    ? appLocalizations.updateSubscription
                    : state.lastSyncAt!.show,
              ),
              onPressed: state.busy
                  ? null
                  : () {
                      unawaited(
                        globalState.safeRun(
                          () => notifier.syncAccount(),
                          silence: false,
                          title: appLocalizations.syncNow,
                        ),
                      );
                    },
            ),
          ],
        ),
        if (state.announcements.isNotEmpty)
          generateSection(
            title: appLocalizations.announcements,
            items: [
              for (final item in state.announcements)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.info),
                  title: Text(item.title),
                  subtitle: item.content.isEmpty ? null : Text(item.content),
                ),
            ],
          ),
        generateSection(
          items: [
            ListItem.open(
              leading: const GlyphIcon(AppGlyphs.sparkle),
              title: Text(appLocalizations.aiModels),
              widget: const XboardAiView(),
            ),
            ListItem.open(
              leading: const GlyphIcon(AppGlyphs.sparkle),
              title: Text(appLocalizations.xboardPlans),
              widget: const XboardPlansView(),
            ),
            ListItem.open(
              leading: const GlyphIcon(AppGlyphs.devices),
              title: Text(appLocalizations.xboardNodes),
              widget: const XboardNodesView(),
            ),
            ListItem.open(
              leading: const GlyphIcon(AppGlyphs.devices),
              title: Text(appLocalizations.devices),
              widget: const XboardDevicesView(),
            ),
            ListItem.open(
              leading: const GlyphIcon(AppGlyphs.exchanges),
              title: Text(appLocalizations.xboardOrders),
              widget: const XboardOrdersView(),
            ),
            ListItem.open(
              leading: const GlyphIcon(AppGlyphs.send),
              title: Text(appLocalizations.xboardTickets),
              widget: const XboardTicketsView(),
            ),
            ListItem.open(
              leading: const GlyphIcon(AppGlyphs.link),
              title: Text(appLocalizations.xboardInvite),
              widget: const XboardInviteView(),
            ),
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.cloudDownload),
              title: Text(appLocalizations.xboardImportSubscription),
              subtitle: Text(appLocalizations.xboardImportSubscriptionDesc),
              onPressed: () {
                unawaited(
                  globalState.safeRun(
                    () => notifier.importSubscription().then(
                      (_) => dialogs.showBanner(
                        currentAppLocalizations.xboardImported,
                      ),
                    ),
                    silence: false,
                    title: appLocalizations.xboardImportSubscription,
                  ),
                );
              },
            ),
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.refresh),
              title: Text(appLocalizations.xboardResetSubscription),
              subtitle: Text(appLocalizations.xboardResetSubscriptionTip),
              onPressed: () {
                unawaited(
                  globalState.safeRun(
                    () => notifier.resetSubscription(),
                    silence: false,
                    title: appLocalizations.xboardResetSubscription,
                  ),
                );
              },
            ),
            DecorationListItem(
              leading: const GlyphIcon(AppGlyphs.close),
              title: Text(appLocalizations.xboardLogout),
              subtitle: Text(appLocalizations.xboardConfirmLogout),
              onPressed: () {
                unawaited(notifier.logout());
              },
            ),
          ],
        ),
      ],
    );
  }
}

String? _healthText(BuildContext context, XboardState state) {
  final l10n = context.appLocalizations;
  return switch (subscriptionHealth(
    authed: state.authed,
    subscribe: state.subscribe,
    bootstrap: state.bootstrap,
    deviceCount: state.devices.isEmpty ? null : state.devices.length,
    syncFailed: state.syncError != null,
  )) {
    SubscriptionHealth.expired => l10n.subscriptionExpired,
    SubscriptionHealth.trafficExhausted => l10n.subscriptionTrafficExhausted,
    SubscriptionHealth.deviceLimitReached => l10n.subscriptionDeviceLimit,
    SubscriptionHealth.noPlan => l10n.accountSummaryNoPlan,
    SubscriptionHealth.banned => l10n.subscriptionBanned,
    SubscriptionHealth.syncFailed => l10n.syncFailedRetry,
    SubscriptionHealth.ok || SubscriptionHealth.signedOut => null,
  };
}

enum _XboardAuthMode { login, register, forget }

class _XboardAuthView extends ConsumerStatefulWidget {
  const _XboardAuthView({required this.baseUrl});

  final String baseUrl;

  @override
  ConsumerState<_XboardAuthView> createState() => _XboardAuthViewState();
}

class _XboardAuthViewState extends ConsumerState<_XboardAuthView> {
  late final TextEditingController _urlController;
  late final TextEditingController _emailController;
  late final TextEditingController _passwordController;
  late final TextEditingController _confirmPasswordController;
  late final TextEditingController _codeController;
  late final TextEditingController _inviteController;
  var _mode = _XboardAuthMode.login;
  var _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _urlController = TextEditingController(text: widget.baseUrl);
    _emailController = TextEditingController();
    _passwordController = TextEditingController();
    _confirmPasswordController = TextEditingController();
    _codeController = TextEditingController();
    _inviteController = TextEditingController();
  }

  @override
  void dispose() {
    _urlController.dispose();
    _emailController.dispose();
    _passwordController.dispose();
    _confirmPasswordController.dispose();
    _codeController.dispose();
    _inviteController.dispose();
    super.dispose();
  }

  String _modeLabel(_XboardAuthMode mode, AppLocalizations l10n) {
    return switch (mode) {
      _XboardAuthMode.login => l10n.xboardLogin,
      _XboardAuthMode.register => l10n.xboardRegister,
      _XboardAuthMode.forget => l10n.xboardForgetPassword,
    };
  }

  Future<void> _submit() async {
    final appLocalizations = context.appLocalizations;
    final url = _urlController.text.trim();
    final email = _emailController.text.trim();
    final password = _passwordController.text;
    if (!isValidPanelBaseUrl(url)) {
      setState(() => _error = appLocalizations.xboardInvalidPanelUrl);
      return;
    }
    if (email.isEmpty) {
      setState(() => _error = appLocalizations.xboardEmail);
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final notifier = ref.read(xboardProvider.notifier);
      await notifier.setBaseUrl(url);
      switch (_mode) {
        case _XboardAuthMode.login:
          await notifier.login(email, password);
        case _XboardAuthMode.register:
          if (password.length < 8) {
            throw XboardException(appLocalizations.xboardPasswordTooShort);
          }
          if (_confirmPasswordController.text != password) {
            throw XboardException(appLocalizations.xboardPasswordMismatch);
          }
          await notifier.register(
            email,
            password,
            inviteCode: _inviteController.text.trim(),
          );
        case _XboardAuthMode.forget:
          await notifier.forgetPassword(
            email,
            _codeController.text.trim(),
            password,
          );
      }
    } catch (e) {
      if (mounted) {
        setState(
          () => _error = userFacingErrorMessage(e, context.appLocalizations),
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appLocalizations = context.appLocalizations;
    final isRegister = _mode == _XboardAuthMode.register;
    final isForget = _mode == _XboardAuthMode.forget;
    return FormPage(
      title: appLocalizations.xboard,
      onSave: _submit,
      saveLabel: _modeLabel(_mode, appLocalizations),
      saving: _saving,
      error: _error,
      children: [
        generateSection(
          items: [
            ListItem<_XboardAuthMode>.options(
              leading: const GlyphIcon(AppGlyphs.account),
              title: Text(appLocalizations.xboardAccount),
              options: _XboardAuthMode.values,
              value: _mode,
              textBuilder: (mode) => _modeLabel(mode, appLocalizations),
              onChanged: (mode) {
                setState(() => _mode = mode);
              },
            ),
            FormRow(
              title: appLocalizations.advancedPanelSettings,
              trailing: FormRowTextField(
                controller: _urlController,
                hintText: appLocalizations.xboardPanelUrlHint,
                keyboardType: TextInputType.url,
                textInputAction: TextInputAction.next,
                autocorrect: false,
                inputFormatters: TextInputLimits.limit(TextInputLimits.url),
              ),
            ),
            FormRow(
              title: appLocalizations.xboardEmail,
              trailing: FormRowTextField(
                controller: _emailController,
                hintText: appLocalizations.required,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                autocorrect: false,
              ),
            ),
            FormRow(
              title: isForget
                  ? appLocalizations.xboardNewPassword
                  : appLocalizations.xboardPassword,
              trailing: FormRowSecretTextField(
                controller: _passwordController,
                hintText: appLocalizations.required,
                textInputAction: isRegister || isForget
                    ? TextInputAction.next
                    : TextInputAction.done,
                onFieldSubmitted: (_) => _submit(),
              ),
            ),
            if (isRegister)
              FormRow(
                title: appLocalizations.xboardConfirmPassword,
                trailing: FormRowSecretTextField(
                  controller: _confirmPasswordController,
                  hintText: appLocalizations.required,
                  textInputAction: TextInputAction.next,
                ),
              ),
            if (isRegister)
              FormRow(
                title: appLocalizations.xboardInviteCodeOptional,
                trailing: FormRowTextField(
                  controller: _inviteController,
                  hintText: appLocalizations.optional,
                  textInputAction: TextInputAction.done,
                  autocorrect: false,
                  onFieldSubmitted: (_) => _submit(),
                ),
              ),
            if (isForget)
              FormRow(
                title: appLocalizations.xboardEmailCode,
                trailing: FormRowTextField(
                  controller: _codeController,
                  hintText: appLocalizations.required,
                  keyboardType: TextInputType.number,
                  textInputAction: TextInputAction.done,
                  onFieldSubmitted: (_) => _submit(),
                ),
              ),
            if (isForget)
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.send),
                title: Text(appLocalizations.xboardSendCode),
                onPressed: () {
                  final email = _emailController.text.trim();
                  if (email.isEmpty) return;
                  unawaited(
                    globalState.safeRun(
                      () => ref
                          .read(xboardProvider.notifier)
                          .sendEmailCode(email),
                      silence: false,
                      title: appLocalizations.xboardSendCode,
                    ),
                  );
                },
              ),
          ],
        ),
      ],
    );
  }
}
