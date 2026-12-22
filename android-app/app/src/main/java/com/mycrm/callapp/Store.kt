package com.mycrm.callapp

import android.content.Context

/** Tiny SharedPreferences wrapper. The device token never leaves this app's private storage. */
class Store(ctx: Context) {
    private val p = ctx.getSharedPreferences("mycrm", Context.MODE_PRIVATE)
    var server: String
        get() = p.getString("server", "") ?: ""
        set(v) = p.edit().putString("server", v.trim().trimEnd('/')).apply()
    var token: String
        get() = p.getString("token", "") ?: ""
        set(v) = p.edit().putString("token", v).apply()
    var folder: String
        get() = p.getString("folder", "/storage/emulated/0/Recordings/Call") ?: ""
        set(v) = p.edit().putString("folder", v).apply()
    /** True once the user saved a folder in the app; the server default no longer overwrites it. */
    var folderLocked: Boolean
        get() = p.getBoolean("folderLocked", false)
        set(v) = p.edit().putBoolean("folderLocked", v).apply()
    var lastCallId: Long
        get() = p.getLong("lastCallId", -1L)
        set(v) = p.edit().putLong("lastCallId", v).apply()
    var status: String
        get() = p.getString("status", "Not connected") ?: ""
        set(v) = p.edit().putString("status", v).apply()
    /** Calls already created on the server and still waiting for their recording: callId|serverCallId|endMillis|phone */
    var pending: Set<String>
        get() = p.getStringSet("pending", emptySet()) ?: emptySet()
        set(v) = p.edit().putStringSet("pending", v).apply()
    val paired get() = server.isNotEmpty() && token.isNotEmpty()
    fun clear() = p.edit().clear().apply()
}

/** Servers must be https, except local development hosts (.local, .test, localhost, emulator). */
fun serverAllowed(url: String): Boolean {
    val u = try { java.net.URI(url) } catch (e: Exception) { return false }
    val host = (u.host ?: return false).lowercase()
    if (u.scheme == "https") return true
    if (u.scheme != "http") return false
    return host == "localhost" || host == "10.0.2.2" || host == "127.0.0.1" || host.endsWith(".local") || host.endsWith(".test")
}
