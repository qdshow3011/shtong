import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/l10n/l10n.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import 'balance_view.dart';
import 'models.dart';
import 'state.dart';

String xboardPeriodLabel(String period, AppLocalizations l10n) {
  return switch (period) {
    'monthly' => l10n.xboardPeriodMonthly,
    'quarterly' => l10n.xboardPeriodQuarterly,
    'half_yearly' => l10n.xboardPeriodHalfYearly,
    'yearly' => l10n.xboardPeriodYearly,
    'two_yearly' => l10n.xboardPeriodTwoYearly,
    'three_yearly' => l10n.xboardPeriodThreeYearly,
    'onetime' => l10n.xboardPeriodOnetime,
    'reset_traffic' => l10n.xboardPeriodResetTraffic,
    _ => period,
  };
}

String xboardOrderStatusLabel(int status, AppLocalizations l10n) {
  return switch (status) {
    0 => l10n.xboardOrderStatusPending,
    1 => l10n.xboardOrderStatusProcessing,
    2 => l10n.xboardOrderStatusCancelled,
    3 => l10n.xboardOrderStatusCompleted,
    4 => l10n.xboardOrderStatusCredited,
    _ => l10n.xboardOrderStatusPending,
  };
}

class XboardPlansView extends ConsumerStatefulWidget {
  /// When true, only AI-related plans (AI-only, combo, AI add-on) are shown;
  /// pure VPN plans are hidden. The panel API returns every plan, so the
  /// AI page filters client-side.
  final bool aiOnly;

  const XboardPlansView({super.key, this.aiOnly = false});

  @override
  ConsumerState<XboardPlansView> createState() => _XboardPlansViewState();
}

class _XboardPlansViewState extends ConsumerState<XboardPlansView> {
  @override
  void initState() {
    super.initState();
    final state = ref.read(xboardProvider);
    unawaited(
      ref
          .read(xboardProvider.notifier)
          .refreshPlans(guest: !state.authed)
          .catchError((Object _) {}),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final plans = widget.aiOnly
        ? state.plans.where((plan) => plan.hasAi).toList()
        : state.plans;
    final appLocalizations = context.appLocalizations;
    return Scaffold(
      title: state.authed
          ? appLocalizations.xboardPlans
          : appLocalizations.xboardGuestPlans,
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: appLocalizations.xboardRefresh,
          isLoading: state.busy,
          onPressed: () {
            unawaited(
              globalState.safeRun(
                () => ref
                    .read(xboardProvider.notifier)
                    .refreshPlans(guest: !state.authed),
                silence: false,
                title: appLocalizations.xboardPlans,
              ),
            );
          },
        ),
      ],
      body: NullStatusSwitcher(
        isLoading: state.plans.isEmpty && state.busy,
        child: ListView(
          padding: context.listInsets.page().copyWith(
            top: context.sectionsTopPadding,
            bottom: 20 + context.bottomInset,
          ),
          children: [
            for (final plan in plans)
              generateSection(
                title: plan.name,
                footer: plan.content.isEmpty ? null : plan.content,
                items: [
                  DecorationListItem(
                    title: Text(
                      plan.isCombo
                          ? appLocalizations.aiPlanTypeCombo
                          : plan.isAiOnly
                          ? appLocalizations.aiPlanTypeAi
                          : appLocalizations.aiPlanTypeVpn,
                    ),
                  ),
                  if (plan.hasVpn)
                    DecorationListItem(
                      title: Text(appLocalizations.xboardTraffic),
                      trailing: Text(formatBytes(plan.transferEnable)),
                    ),
                  if (plan.hasAi && plan.aiQuotaCents != null)
                    DecorationListItem(
                      title: Text(appLocalizations.aiPlanQuota),
                      trailing: Text(formatCnyCents(plan.aiQuotaCents!)),
                    ),
                  if (plan.hasAi && plan.aiKeyLimit != null)
                    DecorationListItem(
                      title: Text(appLocalizations.aiKeyLimit),
                      trailing: Text(plan.aiKeyLimit.toString()),
                    ),
                  if (plan.speedLimit != null)
                    DecorationListItem(
                      title: Text(appLocalizations.xboardSpeedLimit),
                      trailing: Text('${plan.speedLimit} Mbps'),
                    ),
                  if (plan.deviceLimit != null)
                    DecorationListItem(
                      title: Text(appLocalizations.xboardDeviceLimit),
                      trailing: Text(plan.deviceLimit.toString()),
                    ),
                  for (final period in plan.availablePeriods)
                    DecorationListItem(
                      leading: const GlyphIcon(AppGlyphs.sparkle),
                      title: Text(xboardPeriodLabel(period, appLocalizations)),
                      trailing: Text(formatCents(plan.priceFor(period) ?? 0)),
                      onPressed: state.authed
                          ? () {
                              BaseNavigator.push(
                                context,
                                XboardOrderView(plan: plan, period: period),
                              );
                            }
                          : null,
                    ),
                  if (plan.soldOut)
                    DecorationListItem(
                      title: Text(appLocalizations.xboardSoldOut),
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

class XboardOrderView extends ConsumerStatefulWidget {
  const XboardOrderView({super.key, required this.plan, required this.period});

  final XboardPlan plan;
  final String period;

  @override
  ConsumerState<XboardOrderView> createState() => _XboardOrderViewState();
}

class _XboardOrderViewState extends ConsumerState<XboardOrderView> {
  String? _tradeNo;
  XboardCheckoutResult? _checkout;
  int? _status;
  int? _shortfall;
  int? _balanceAtShortfall;
  var _recharged = false;
  var _busy = false;

  int get _price => widget.plan.priceFor(widget.period) ?? 0;

  @override
  void initState() {
    super.initState();
    final notifier = ref.read(xboardProvider.notifier);
    unawaited(notifier.refreshPaymentMethods().catchError((Object _) {}));
    unawaited(notifier.refreshBalance().catchError((Object _) {}));
  }

  Future<void> _run(Future<void> Function() run) async {
    setState(() => _busy = true);
    try {
      await run();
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
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _checkoutWith(XboardPaymentMethod method) async {
    await _run(() async {
      final notifier = ref.read(xboardProvider.notifier);
      final tradeNo =
          _tradeNo ?? await notifier.createOrder(widget.plan.id, widget.period);
      final result = await notifier.checkout(tradeNo, method.id);
      if (!mounted) return;
      setState(() {
        _tradeNo = tradeNo;
        _checkout = result;
        _status = 0;
      });
      await notifier.refreshOrders();
      final url = result.paymentUrl;
      if (url != null) {
        await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
      }
    });
  }

  Future<void> _checkoutWithBalance() async {
    await _run(() async {
      final notifier = ref.read(xboardProvider.notifier);
      final tradeNo =
          _tradeNo ?? await notifier.createOrder(widget.plan.id, widget.period);
      final result = await notifier.payWithBalance(tradeNo);
      if (!mounted) return;
      setState(() {
        _tradeNo = tradeNo;
        if (result.isInsufficientBalance) {
          _checkout = null;
          _status = 0;
          _balanceAtShortfall = result.balance;
          _shortfall =
              result.shortfall ??
              (_price - (result.balance ?? 0)).clamp(0, _price).toInt();
        } else {
          _checkout = result;
          _status = result.isPaid ? 3 : 0;
          _shortfall = null;
          _balanceAtShortfall = null;
        }
      });
      await notifier.refreshOrders();
    });
  }

  Future<void> _rechargeShortfall() async {
    final shortfall = _shortfall;
    if (shortfall == null) return;
    await BaseNavigator.push(
      context,
      XboardBalanceView(initialAmountCents: shortfall),
    );
    if (!mounted) return;
    setState(() => _recharged = true);
    await ref
        .read(xboardProvider.notifier)
        .refreshBalance()
        .catchError((Object _) {});
  }

  Future<void> _poll() async {
    final tradeNo = _tradeNo;
    if (tradeNo == null) return;
    await _run(() async {
      final status = await ref
          .read(xboardProvider.notifier)
          .checkOrder(tradeNo);
      if (!mounted) return;
      setState(() => _status = status);
      if (status == 3) {
        await ref.read(xboardProvider.notifier).refreshOrders();
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final appLocalizations = context.appLocalizations;
    final state = ref.watch(xboardProvider);
    final checkout = _checkout;
    return Scaffold(
      title: widget.plan.name,
      isLoading: _busy || state.busy,
      body: ListView(
        padding: context.listInsets.page().copyWith(
          top: context.sectionsTopPadding,
          bottom: 20 + context.bottomInset,
        ),
        children: [
          generateSection(
            title: appLocalizations.xboardPlans,
            items: [
              DecorationListItem(
                title: Text(appLocalizations.xboardPeriod),
                trailing: Text(
                  xboardPeriodLabel(widget.period, appLocalizations),
                ),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardTotal),
                trailing: Text(formatCents(_price)),
              ),
              if (_tradeNo != null)
                DecorationListItem(
                  title: Text(appLocalizations.xboardOrderNumber),
                  trailing: Text(_tradeNo!),
                ),
              if (_status != null)
                DecorationListItem(
                  title: Text(appLocalizations.xboardOrderStatus),
                  trailing: Text(
                    xboardOrderStatusLabel(_status!, appLocalizations),
                  ),
                ),
            ],
          ),
          if (checkout == null && _shortfall != null)
            generateSection(
              title: appLocalizations.xboardBalanceInsufficient,
              items: [
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.warning),
                  title: Text(appLocalizations.xboardBalanceInsufficient),
                  subtitle: Text(
                    '${appLocalizations.xboardBalance} '
                    '${formatCents(_balanceAtShortfall ?? state.balanceInfo?.balance ?? 0)}'
                    ' · ${appLocalizations.xboardShortfall} '
                    '${formatCents(_shortfall!)}',
                  ),
                ),
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.addCircle),
                  title: Text(appLocalizations.xboardRechargeShortfall),
                  trailing: Text(formatCents(_shortfall!)),
                  onPressed: _busy ? null : _rechargeShortfall,
                ),
                if (_recharged)
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.checkCircle),
                    title: Text(appLocalizations.xboardContinueBalancePay),
                    onPressed: _busy ? null : _checkoutWithBalance,
                  ),
              ],
            ),
          if (checkout == null)
            generateSection(
              title: appLocalizations.xboardPaymentMethod,
              items: [
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.exchanges),
                  title: Text(appLocalizations.xboardBalancePay),
                  subtitle: Text(
                    '${appLocalizations.xboardBalance} '
                    '${formatCents(state.balanceInfo?.balance ?? state.userInfo?.balance ?? 0)}',
                  ),
                  trailing: Text(formatCents(_price)),
                  onPressed: _busy ? null : _checkoutWithBalance,
                ),
                for (final method in state.paymentMethods)
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.exchanges),
                    title: Text(method.name),
                    subtitle: Text(
                      '${appLocalizations.xboardHandlingFee}: '
                      '${formatCents(method.handlingFeeFixed + _price * method.handlingFeePercent ~/ 100)}',
                    ),
                    trailing: Text(
                      formatCents(
                        _price +
                            method.handlingFeeFixed +
                            _price * method.handlingFeePercent ~/ 100,
                      ),
                    ),
                    onPressed: _busy ? null : () => _checkoutWith(method),
                  ),
                if (state.paymentMethods.isEmpty)
                  DecorationListItem(
                    title: Text(appLocalizations.xboardPaymentMethod),
                    onPressed: () {
                      unawaited(
                        globalState.safeRun(
                          () => ref
                              .read(xboardProvider.notifier)
                              .refreshPaymentMethods(),
                          silence: false,
                          title: appLocalizations.xboardPaymentMethod,
                        ),
                      );
                    },
                  ),
              ],
            )
          else
            XboardPaymentResultSection(checkout: checkout, onCheck: _poll),
        ],
      ),
    );
  }
}
