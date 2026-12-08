package io.shtong.app

import android.app.Application
import android.content.Context
import io.shtong.app.common.GlobalState

class ShtongApplication : Application() {
    override fun attachBaseContext(base: Context?) {
        super.attachBaseContext(base)
        GlobalState.init(this)
    }
}
