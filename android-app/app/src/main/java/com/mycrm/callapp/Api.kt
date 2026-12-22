package com.mycrm.callapp

import org.json.JSONObject
import java.io.DataOutputStream
import java.io.File
import java.net.HttpURLConnection
import java.net.URL

/** Minimal client for the MyCRM REST API (/wp-json/mycrm/v1). No third-party HTTP library. */
class Api(private val server: String, private val token: String = "") {
    class Result(val code: Int, val json: JSONObject)

    private fun open(path: String, method: String): HttpURLConnection {
        val c = URL("$server/wp-json/mycrm/v1/$path").openConnection() as HttpURLConnection
        c.requestMethod = method
        c.connectTimeout = 15000
        c.readTimeout = 60000
        c.setRequestProperty("Accept", "application/json")
        if (token.isNotEmpty()) c.setRequestProperty("X-CRM-Device-Token", token)
        return c
    }

    private fun read(c: HttpURLConnection): Result {
        val code = c.responseCode
        val stream = if (code in 200..299) c.inputStream else c.errorStream
        val text = stream?.bufferedReader()?.use { it.readText() } ?: "{}"
        return Result(code, runCatching { JSONObject(text) }.getOrDefault(JSONObject()))
    }

    fun postJson(path: String, body: JSONObject): Result {
        val c = open(path, "POST")
        c.doOutput = true
        c.setRequestProperty("Content-Type", "application/json")
        c.outputStream.use { it.write(body.toString().toByteArray()) }
        return read(c)
    }

    fun get(path: String): Result = read(open(path, "GET"))

    fun upload(path: String, fields: Map<String, String>, file: File): Result {
        val boundary = "----mycrm" + System.currentTimeMillis()
        val c = open(path, "POST")
        c.doOutput = true
        c.setChunkedStreamingMode(64 * 1024)
        c.setRequestProperty("Content-Type", "multipart/form-data; boundary=$boundary")
        DataOutputStream(c.outputStream).use { out ->
            for ((k, v) in fields) {
                out.write("--$boundary\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n".toByteArray(Charsets.UTF_8))
            }
            out.write("--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"${file.name.replace("\"", "")}\"\r\n".toByteArray(Charsets.UTF_8))
            out.writeBytes("Content-Type: application/octet-stream\r\n\r\n")
            file.inputStream().use { it.copyTo(out) }
            out.writeBytes("\r\n--$boundary--\r\n")
        }
        return read(c)
    }
}
