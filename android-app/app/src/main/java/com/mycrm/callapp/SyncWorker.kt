package com.mycrm.callapp

import android.content.Context
import android.provider.CallLog
import androidx.work.Worker
import androidx.work.WorkerParameters
import org.json.JSONObject
import java.io.File
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

/**
 * 1. Sends new phone call-log rows to the CRM (call-events, idempotent by provider_call_id).
 * 2. Finds the matching recording file in the configured folder and uploads it.
 */
class SyncWorker(ctx: Context, params: WorkerParameters) : Worker(ctx, params) {
    private val store = Store(ctx)

    override fun doWork(): Result {
        if (!store.paired) return Result.success()
        if (store.lastCallId < 0) return Result.success() // not initialised yet (permission pending): never back-fill history
        val api = Api(store.server, store.token)
        return try {
            val hb = api.postJson("devices/heartbeat", JSONObject())
            if (hb.code == 401) { store.status = "Disconnected by CRM. Pair again."; store.token = ""; return Result.success() }
            if (!store.folderLocked) hb.json.optJSONObject("config")?.optString("recording_path")?.takeIf { it.isNotEmpty() }?.let { store.folder = it }
            sendCalls(api)
            uploadRecordings(api)
            store.status = "Last sync " + SimpleDateFormat("d MMM HH:mm", Locale.getDefault()).format(Date())
            Result.success()
        } catch (e: Exception) {
            store.status = "Sync failed: " + (e.message ?: e.javaClass.simpleName)
            Result.retry()
        }
    }

    private fun serverTime(millis: Long): String {
        val f = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss'Z'", Locale.US)
        f.timeZone = TimeZone.getTimeZone("UTC")
        return f.format(Date(millis))
    }

    private fun sendCalls(api: Api) {
        val cols = arrayOf(CallLog.Calls._ID, CallLog.Calls.NUMBER, CallLog.Calls.TYPE, CallLog.Calls.DATE, CallLog.Calls.DURATION)
        val last = store.lastCallId
        val pending = store.pending.toMutableSet()
        var maxSaved = last
        try { applicationContext.contentResolver.query(
            CallLog.Calls.CONTENT_URI, cols, "${CallLog.Calls._ID} > ?", arrayOf(last.toString()), "${CallLog.Calls._ID} ASC"
        )?.use { c ->
            var maxId = last
            while (c.moveToNext()) {
                val id = c.getLong(0); val number = c.getString(1) ?: ""; val type = c.getInt(2)
                val start = c.getLong(3); val dur = c.getLong(4)
                if (number.isEmpty()) { maxId = id; continue }
                val body = JSONObject()
                    .put("phone", number)
                    .put("direction", if (type == CallLog.Calls.INCOMING_TYPE) "incoming" else "outgoing")
                    .put("disposition", if (dur > 0) "connected" else "rnr")
                    .put("duration_seconds", dur)
                    .put("called_at", serverTime(start))
                    .put("provider_call_id", "android-$id")
                    .put("consent", 1)
                val r = api.postJson("devices/call-events", body)
                if (r.code !in 200..299) throw RuntimeException("call-events HTTP ${r.code}")
                if (dur > 0) pending.add("$id|${r.json.optLong("call_id")}|${start + dur * 1000}|$number")
                maxId = id
                // Save after every row: a later failure must not lose calls the server already has.
                store.pending = pending; store.lastCallId = maxId; maxSaved = maxId
            }
            store.lastCallId = maxId
        } ?: throw SecurityException("Call log permission missing")
        } finally { store.pending = pending; if (maxSaved > last) store.lastCallId = maxSaved }
    }

    private fun uploadRecordings(api: Api) {
        val dir = listOf(store.folder) .plus(CANDIDATES).map { File(it) }.firstOrNull { it.isDirectory && it.canRead() }
        if (dir == null) { store.status = "Recording folder not found. Set it in the CRM (Mobile App page)."; return }
        val files = dir.listFiles { f -> f.isFile && f.extension.lowercase() in EXT } ?: return
        val left = store.pending.toMutableSet()
        for (entry in store.pending) {
            val parts = entry.split("|", limit = 4)
            val serverId = parts[1].toLongOrNull() ?: continue
            if (serverId <= 0L) { left.remove(entry); continue } // server never created this call; nothing to attach to
            val end = parts[2].toLongOrNull() ?: continue
            // Dialers finish writing a few seconds after hangup; wait up to 2 min, give up after 24 h.
            val age = System.currentTimeMillis() - end
            if (age > 24 * 3600_000L) { left.remove(entry); continue }
            val digits = (parts.getOrNull(3) ?: "").filter { it.isDigit() }.takeLast(10)
            val near = files.filter { Math.abs(it.lastModified() - end) <= 3 * 60_000L && it.length() > 0 }
            // Prefer a file whose name contains the caller's number; fall back to nearest in time.
            val match = (near.filter { digits.length >= 7 && it.name.filter { ch -> ch.isDigit() }.contains(digits) }.ifEmpty { near })
                .minByOrNull { Math.abs(it.lastModified() - end) } ?: continue
            if (System.currentTimeMillis() - match.lastModified() < 20_000L) continue
            val r = api.upload("devices/recordings/upload", mapOf("call_id" to serverId.toString()), match)
            if (r.code == 413) { store.status = "Recording too large for the server limit. Ask admin to raise PHP upload size."; left.remove(entry) }
            else if (r.code in 200..299 || r.code == 404 || r.code == 422) left.remove(entry)
        }
        store.pending = left
    }

    companion object {
        val CANDIDATES = listOf("/storage/emulated/0/Recordings/Call", "/storage/emulated/0/Recordings/Call recordings",
            "/storage/emulated/0/MIUI/sound_recorder/call_rec", "/storage/emulated/0/Call", "/storage/emulated/0/CallRecordings",
            "/storage/emulated/0/Music/Recordings/Call Recordings", "/storage/emulated/0/Sounds/CallRecord", "/storage/emulated/0/Record/Call")
        val EXT = setOf("mp3", "m4a", "wav", "ogg", "amr", "aac", "3gp", "opus")
    }
}
