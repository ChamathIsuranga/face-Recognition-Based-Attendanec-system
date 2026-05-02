package com.example.frapp

import android.Manifest
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.os.Bundle
import android.widget.Button
import android.widget.EditText
import android.widget.ImageView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import okhttp3.MultipartBody
import okhttp3.RequestBody
import okhttp3.ResponseBody
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import retrofit2.*
import retrofit2.converter.gson.GsonConverterFactory
import java.io.File
import java.io.FileOutputStream

class RegisterActivity : AppCompatActivity() {

    private lateinit var etStudentId: EditText
    private lateinit var imagePreview: ImageView
    private var capturedBitmap: Bitmap? = null

    // Camera launcher
    private val cameraLauncher =
        registerForActivityResult(ActivityResultContracts.TakePicturePreview()) { result ->
            if (result != null) {
                capturedBitmap = result
                imagePreview.setImageBitmap(result)
            }
        }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_register)

        etStudentId = findViewById(R.id.etStudentId)
        imagePreview = findViewById(R.id.imagePreview)

        val btnCapture: Button = findViewById(R.id.btnCapture)
        val btnSubmit: Button = findViewById(R.id.btnRegister)

        btnCapture.setOnClickListener { openCamera() }
        btnSubmit.setOnClickListener { submitRegistration() }
    }

    private fun openCamera() {
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA)
            == PackageManager.PERMISSION_GRANTED
        ) {
            cameraLauncher.launch(null)
        } else {
            requestPermissions(arrayOf(Manifest.permission.CAMERA), 101)
        }
    }

    private fun submitRegistration() {

        if (capturedBitmap == null) {
            Toast.makeText(this, "Capture image first", Toast.LENGTH_SHORT).show()
            return
        }

        if (etStudentId.text.toString().trim().isEmpty()) {
            Toast.makeText(this, "Enter Employee Code", Toast.LENGTH_SHORT).show()
            return
        }

        try {
            val file = File(cacheDir, "register.jpg")
            val fos = FileOutputStream(file)
            capturedBitmap!!.compress(Bitmap.CompressFormat.JPEG, 90, fos)
            fos.flush()
            fos.close()

            val employeeCodeBody =
                etStudentId.text.toString()
                    .toRequestBody("text/plain".toMediaTypeOrNull())

            val requestFile =
                file.asRequestBody("image/jpeg".toMediaTypeOrNull())

            val imagePart =
                MultipartBody.Part.createFormData(
                    "image",
                    file.name,
                    requestFile
                )

            val retrofit = Retrofit.Builder()
                .baseUrl("http://10.0.2.2:5000/")
                //.baseUrl("http://192.168.8.101:5000/")
                .addConverterFactory(GsonConverterFactory.create())
                .build()

            val service = retrofit.create(ApiService::class.java)

            service.registerUser(employeeCodeBody, imagePart)
                .enqueue(object : Callback<ResponseBody> {

                    override fun onResponse(
                        call: Call<ResponseBody>,
                        response: Response<ResponseBody>
                    ) {
                        if (response.isSuccessful) {
                            Toast.makeText(
                                this@RegisterActivity,
                                "Registered Successfully!",
                                Toast.LENGTH_LONG
                            ).show()
                            finish()
                        } else {
                            Toast.makeText(
                                this@RegisterActivity,
                                "Server Error: ${response.code()}",
                                Toast.LENGTH_LONG
                            ).show()
                        }
                    }

                    override fun onFailure(
                        call: Call<ResponseBody>,
                        t: Throwable
                    ) {
                        Toast.makeText(
                            this@RegisterActivity,
                            "Failed: ${t.message}",
                            Toast.LENGTH_LONG
                        ).show()
                    }
                })

        } catch (e: Exception) {
            e.printStackTrace()
            Toast.makeText(this, "Error: ${e.message}", Toast.LENGTH_LONG).show()
        }
    }
}