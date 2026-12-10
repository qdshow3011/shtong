import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import 'balance_view.dart';
import 'models.dart';
import 'plans_view.dart';
import 'state.dart';

class XboardOrdersView extends ConsumerStatefulWidget {
  const XboardOrdersView({super.key});

  @override
  ConsumerState<XboardOrdersView> createState() => _XboardOrdersViewState();
}

class _XboardOrdersViewState extends ConsumerState<XboardOrdersView> {
  @override
  void initState() {
    super.initState();
    unawaited(
      ref
          .read(xboardProvider.notifier)
          .refreshOrders()
          .catchError((Object _) {}),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final appLocalizations = context.appLocalizations;
    return Scaffold(
      title: appLocalizations.xboardOrders,
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: appLocalizations.xboardRefresh,
          isLoading: state.busy,
          onPressed: () {
            unawaited(
              globalState.safeRun(
                () => ref.read(xboardProvider.notifier).refreshOrders(),
                silence: false,
                title: appLocalizations.xboardOrders,
              ),
            );
          },
        ),
      ],
      body: NullStatusSwitcher(
        isLoading: state.orders.isEmpty && state.busy,
        child: ListView(
          padding: context.listInsets.page().copyWith(
            top: context.sectionsTopPadding,
            bottom: 20 + context.bottomInset,
          ),
          children: [
            generateSection(
              items: [
                for (final order in state.orders)
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.exchanges),
                    title: Text(order.plan?.name ?? order.tradeNo),
                    subtitle: Text(
                      [
                        order.tradeNo,
                        formatCents(order.totalAmount),
                        DateTime.fromMillisecondsSinceEpoch(
                          order.createdAt * 1000,
                        ).show,
                      ].join(' · '),
                    ),
                    trailing: Text(
                      xboardOrderStatusLabel(order.status, appLocalizations),
                    ),
                    onPressed: () {
                      BaseNavigator.push(
                        context,
                        XboardOrderDetailView(order: order),
                      );
                    },
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class XboardOrderDetailView extends ConsumerStatefulWidget {
  const XboardOrderDetailView({super.key, required this.order});

  final XboardOrder order;

  @override
  ConsumerState<XboardOrderDetailView> createState() =>
      _XboardOrderDetailViewState();
}

class _XboardOrderDetailViewState extends ConsumerState<XboardOrderDetailView> {
  var _busy = false;
  XboardCheckoutResult? _checkout;
  late XboardOrder _order;
  int? _shortfall;
  int? _balanceAtShortfall;
  var _recharged = false;

  @override
  void initState() {
    super.initState();
    _order = widget.order;
    if (widget.order.status == 0) {
      final notifier = ref.read(xboardProvider.notifier);
      unawaited(notifier.refreshPaymentMethods().catchError((Object _) {}));
      unawaited(notifier.refreshBalance().catchError((Object _) {}));
      unawaited(_refreshDetail());
    }
  }

  Future<void> _refreshDetail() async {
    try {
      final order = await ref
          .read(xboardProvider.notifier)
          .orderDetail(widget.order.tradeNo);
      if (mounted) setState(() => _order = order);
    } catch (_) {}
  }

  Future<void> _payWith(XboardPaymentMethod method) async {
    setState(() => _busy = true);
    try {
      final result = await ref
          .read(xboardProvider.notifier)
          .checkout(widget.order.tradeNo, method.id);
      if (!mounted) return;
      setState(() => _checkout = result);
      final url = result.paymentUrl;
      if (url != null) {
        await launchUrl(
          Uri.parse(url),
          mode: LaunchMode.externalApplication,
        );
      }
      await ref.read(xboardProvider.notifier).refreshOrders();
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

  Future<void> _payWithBalance() async {
    setState(() => _busy = true);
    try {
      final result = await ref
          .read(xboardProvider.notifier)
          .payWithBalance(_order.tradeNo);
      if (!mounted) return;
      setState(() {
        if (result.isInsufficientBalance) {
          _checkout = null;
          _balanceAtShortfall = result.balance;
          _shortfall =
              result.shortfall ??
              (_order.totalAmount - (result.balance ?? 0))
                  .clamp(0, _order.totalAmount)
                  .toInt();
        } else {
          _checkout = result;
          _shortfall = null;
          _balanceAtShortfall = null;
        }
      });
      if (result.isPaid) await _refreshDetail();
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
    setState(() => _busy = true);
    try {
      final status = await ref
          .read(xboardProvider.notifier)
          .checkOrder(widget.order.tradeNo);
      if (!mounted) return;
      dialogs.showBanner(
        xboardOrderStatusLabel(status, context.appLocalizations),
      );
      if (status != _order.status) {
        await ref.read(xboardProvider.notifier).refreshOrders();
        await _refreshDetail();
      }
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

  @override
  Widget build(BuildContext context) {
    final appLocalizations = context.appLocalizations;
    final state = ref.watch(xboardProvider);
    final order = _order;
    final checkout = _checkout;
    return Scaffold(
      title: order.tradeNo,
      isLoading: _busy,
      body: ListView(
        padding: context.listInsets.page().copyWith(
          top: context.sectionsTopPadding,
          bottom: 20 + context.bottomInset,
        ),
        children: [
          generateSection(
            items: [
              DecorationListItem(
                title: Text(appLocalizations.xboardPlan),
                trailing: Text(order.plan?.name ?? '-'),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardPeriod),
                trailing: Text(
                  xboardPeriodLabel(order.period, appLocalizations),
                ),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardTotal),
                trailing: Text(formatCents(order.totalAmount)),
              ),
              if (order.handlingAmount > 0)
                DecorationListItem(
                  title: Text(appLocalizations.xboardHandlingFee),
                  trailing: Text(formatCents(order.handlingAmount)),
                ),
              if (order.balance != null)
                DecorationListItem(
                  title: Text(appLocalizations.xboardBalance),
                  trailing: Text(formatCents(order.balance!)),
                ),
              if (order.shortfall != null && order.shortfall! > 0)
                DecorationListItem(
                  title: Text(appLocalizations.xboardShortfall),
                  trailing: Text(formatCents(order.shortfall!)),
                ),
              DecorationListItem(
                title: Text(appLocalizations.xboardOrderStatus),
                trailing: Text(
                  xboardOrderStatusLabel(order.status, appLocalizations),
                ),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardCreatedAt),
                trailing: Text(
                  DateTime.fromMillisecondsSinceEpoch(
                    order.createdAt * 1000,
                  ).show,
                ),
              ),
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.refresh),
                title: Text(appLocalizations.xboardOrderCheck),
                onPressed: _poll,
              ),
              if (order.status == 0 && checkout == null && _shortfall != null)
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
              if (order.status == 0 && checkout == null && _shortfall != null)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.addCircle),
                  title: Text(appLocalizations.xboardRechargeShortfall),
                  trailing: Text(formatCents(_shortfall!)),
                  onPressed: _busy ? null : _rechargeShortfall,
                ),
              if (order.status == 0 &&
                  checkout == null &&
                  _shortfall != null &&
                  _recharged)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.checkCircle),
                  title: Text(appLocalizations.xboardContinueBalancePay),
                  onPressed: _busy ? null : _payWithBalance,
                ),
              if (order.status == 0 && checkout == null)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.exchanges),
                  title: Text(
                    '${appLocalizations.xboardOrderPay} · '
                    '${appLocalizations.xboardBalancePay}',
                  ),
                  subtitle: Text(
                    '${appLocalizations.xboardBalance} '
                    '${formatCents(state.balanceInfo?.balance ?? state.userInfo?.balance ?? order.balance ?? 0)}',
                  ),
                  trailing: Text(formatCents(order.totalAmount)),
                  onPressed: _busy ? null : _payWithBalance,
                ),
              if (order.status == 0 && checkout == null)
                for (final method in state.paymentMethods)
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.exchanges),
                    title: Text(
                      '${appLocalizations.xboardOrderPay} · ${method.name}',
                    ),
                    onPressed: _busy ? null : () => _payWith(method),
                  ),
              if (checkout?.isPaid ?? false)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.checkCircle),
                  title: Text(appLocalizations.xboardOrderPaid),
                ),
              if (checkout?.paymentCode != null &&
                  QrCodeView.fits(checkout!.paymentCode!))
                Center(child: QrCodeView(data: checkout.paymentCode!)),
              if (checkout?.paymentUrl != null)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.openExternal),
                  title: Text(appLocalizations.xboardOpenPayment),
                  subtitle: Text(checkout!.paymentUrl!),
                  onPressed: () {
                    unawaited(
                      launchUrl(
                        Uri.parse(checkout.paymentUrl!),
                        mode: LaunchMode.externalApplication,
                      ),
                    );
                  },
                ),
              if (order.status == 0)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.close),
                  title: Text(appLocalizations.xboardOrderCancel),
                  onPressed: () {
                    unawaited(
                      globalState.safeRun(
                        () => ref
                            .read(xboardProvider.notifier)
                            .cancelOrder(order.tradeNo),
                        silence: false,
                        title: appLocalizations.xboardOrderCancel,
                      ),
                    );
                  },
                ),
            ],
          ),
        ],
      ),
    );
  }
}
