package com.mycrm.callapp

import android.Manifest
import android.app.Activity
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.provider.Settings
import android.text.InputType
import android.view.Gravity
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import org.json.JSONObject
import kotlin.concurrent.thread

/** One screen: pair with the CRM, pick the recording folder, grant permissions, sync. */
class MainActivity : Activity() {
    private lateinit var store: Store
    private lateinit var server: EditText
    private lateinit var code: EditText
    private lateinit var name: EditText
    private lateinit var folder: EditText
    private lateinit var status: TextView

    override fun onCreate(b: Bundle?) {
        super.onCreate(b)
        store = Store(this)
        val pad = (16 * resources.displayMetrics.density).toInt()
        val col = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(pad, pad * 2, pad, pad) }
        fun label(t: String) = TextView(this).apply { text = t; textSize = 13f; setPadding(0, pad, 0, 0) }
        fun field(hint: String, v: String) = EditText(this).apply { this.hint = hint; setText(v); inputType = InputType.TYPE_CLASS_TEXT; setSingleLine() }
        col.addView(TextView(this).apply { text = "MyCRM Call App"; textSize = 24f; gravity = Gravity.START })
        status = TextView(this).apply { textSize = 14f; setPadding(0, pad / 2, 0, 0) }
        col.addView(status)
        col.addView(label("Server address (from CRM → Mobile App)")); server = field("https://crm.example.com", store.server); server.inputType = InputType.TYPE_TEXT_VARIATION_URI; col.addView(server)
        col.addView(label("Pairing code")); code = field("8 letters", ""); code.inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_CAP_CHARACTERS; col.addView(code)
        col.addView(label("Phone name")); name = field("e.g. Ravi — Samsung A54", Build.MODEL); col.addView(name)
        col.addView(Button(this).apply { text = "Connect"; setOnClickListener { connect() } })
        col.addView(label("Recording folder on this phone")); folder = field("/storage/emulated/0/Recordings/Call", store.folder); col.addView(folder)
        col.addView(Button(this).apply { text = "Save folder"; setOnClickListener { store.folder = folder.text.toString().trim(); store.folderLocked = true; toast("Folder saved") } })
        col.addView(Button(this).apply { text = "Allow permissions"; setOnClickListener { askPermissions() } })
        col.addView(Button(this).apply { text = "Sync now"; setOnClickListener { Scheduler.now(this@MainActivity); toast("Sync started"); refresh() } })
        col.addView(Button(this).apply {
            text = "Allow background sync (battery)"
            setOnClickListener {
                try { startActivity(Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:$packageName"))) }
                catch (e: Exception) { startActivity(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)) }
            }
        })
        col.addView(Button(this).apply { text = "Disconnect"; setOnClickListener { Scheduler.stop(this@MainActivity); store.clear(); refresh(); toast("Disconnected") } })
        setContentView(ScrollView(this).apply { addView(col) })
        handleLink(intent)
        refresh()
    }

    override fun onNewIntent(i: Intent) { super.onNewIntent(i); handleLink(i); refresh() }
    override fun onResume() { super.onResume(); refresh() }

    private fun handleLink(i: Intent?) {
        val d = i?.data ?: return
        if (d.scheme != "mycrmapp") return
        // Never auto-connect from a link: a phishing link could point the phone at another server.
        val s = d.getQueryParameter("server")?.trim()?.trimEnd('/') ?: return
        val c = d.getQueryParameter("code")?.trim() ?: return
        if (!serverAllowed(s)) { toast("Link refused: server must use https"); return }
        server.setText(s); code.setText(c)
        val host = try { java.net.URI(s).host ?: s } catch (e: Exception) { s }
        android.app.AlertDialog.Builder(this)
            .setTitle("Connect to this CRM?")
            .setMessage("This phone will send call details and recordings to:\n\n$host\n\nOnly continue if you opened this link from your own company CRM.")
            .setPositiveButton("Connect") { _, _ -> connect() }
            .setNegativeButton("Cancel", null).show()
    }

    private fun refresh() {
        status.text = if (store.paired) "Connected · ${store.status}" else store.status
        folder.setText(store.folder)
    }

    private fun connect() {
        val s = server.text.toString().trim().trimEnd('/')
        val c = code.text.toString().trim().uppercase()
        if (s.isEmpty() || c.isEmpty()) { toast("Enter server and code"); return }
        if (!serverAllowed(s)) { toast("Server must start with https://"); return }
        thread {
            try {
                val r = Api(s).postJson("devices/pair", JSONObject().put("pairing_code", c).put("name", name.text.toString().trim()))
                runOnUiThread {
                    if (r.code in 200..299 && r.json.optString("device_token").isNotEmpty()) {
                        store.server = s; store.token = r.json.getString("device_token"); store.lastCallId = -1L; store.pending = emptySet()
                        store.status = "Paired"
                        initLastCallId(); askPermissions(); Scheduler.start(this)
                        if (store.lastCallId >= 0) Scheduler.now(this)  // otherwise wait for the call-log permission result
                        toast("Connected")
                    } else toast(r.json.optString("message", "Pairing failed (${r.code})"))
                    refresh()
                }
            } catch (e: Exception) { runOnUiThread { toast("Cannot reach server: ${e.message}") } }
        }
    }

    /** Do not back-fill old call history: start from the newest call-log row at pairing time. */
    private fun initLastCallId() {
        if (checkSelfPermission(Manifest.permission.READ_CALL_LOG) != PackageManager.PERMISSION_GRANTED) return
        val args = android.os.Bundle().apply {
            putStringArray(android.content.ContentResolver.QUERY_ARG_SORT_COLUMNS, arrayOf(android.provider.CallLog.Calls._ID))
            putInt(android.content.ContentResolver.QUERY_ARG_SORT_DIRECTION, android.content.ContentResolver.QUERY_SORT_DIRECTION_DESCENDING)
            putInt(android.content.ContentResolver.QUERY_ARG_LIMIT, 1)
        }
        contentResolver.query(android.provider.CallLog.Calls.CONTENT_URI, arrayOf(android.provider.CallLog.Calls._ID), args, null)
            ?.use { store.lastCallId = if (it.moveToFirst()) it.getLong(0) else 0L }
    }

    private fun askPermissions() {
        val need = mutableListOf(Manifest.permission.READ_CALL_LOG)
        if (Build.VERSION.SDK_INT >= 33) need.add(Manifest.permission.READ_MEDIA_AUDIO) else need.add(Manifest.permission.READ_EXTERNAL_STORAGE)
        requestPermissions(need.toTypedArray(), 1)
        if (Build.VERSION.SDK_INT >= 30 && !Environment.isExternalStorageManager()) {
            startActivity(Intent(Settings.ACTION_MANAGE_APP_ALL_FILES_ACCESS_PERMISSION, Uri.parse("package:$packageName")))
        }
    }

    override fun onRequestPermissionsResult(rc: Int, p: Array<out String>, r: IntArray) {
        super.onRequestPermissionsResult(rc, p, r)
        if (store.paired && store.lastCallId < 0) initLastCallId()
        if (store.paired && store.lastCallId >= 0) Scheduler.now(this)
    }

    private fun toast(m: String) = Toast.makeText(this, m, Toast.LENGTH_LONG).show()
}
