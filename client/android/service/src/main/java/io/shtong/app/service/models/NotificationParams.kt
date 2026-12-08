package io.shtong.app.service.models

data class NotificationParams(
    val title: String = "Shtong",
    val stopText: String = "STOP",
    val onlyStatisticsProxy: Boolean = false,
    val showStopAction: Boolean = true,
)
