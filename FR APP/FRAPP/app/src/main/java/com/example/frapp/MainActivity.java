package com.example.frapp;

import android.Manifest;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.media.Image;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.widget.Button;
import android.widget.TextView;

import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.camera.core.*;
import androidx.camera.lifecycle.ProcessCameraProvider;
import androidx.camera.view.PreviewView;
import androidx.core.app.ActivityCompat;
import androidx.core.content.ContextCompat;

import com.google.common.util.concurrent.ListenableFuture;
import com.google.mlkit.vision.common.InputImage;
import com.google.mlkit.vision.face.*;

import java.io.File;
import java.util.concurrent.Executors;

import okhttp3.MediaType;
import okhttp3.MultipartBody;
import okhttp3.OkHttpClient;
import okhttp3.RequestBody;

import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;
import retrofit2.Retrofit;
import retrofit2.converter.gson.GsonConverterFactory;

public class MainActivity extends AppCompatActivity {

    private PreviewView previewView;
    private TextView txtResult;

    // State control variables
    private boolean isProcessing = false;
    private boolean blinkDetected = false;

    // Cooldown control
    private long lastScanTime = 0;
    private static final long SCAN_COOLDOWN = 2000;

    private ApiService apiService;
    private FaceDetector detector;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_main);

        previewView = findViewById(R.id.previewView);
        txtResult = findViewById(R.id.txtResult);
        Button btnRegister = findViewById(R.id.btnRegister);

        btnRegister.setOnClickListener(v -> {
            startActivity(new Intent(MainActivity.this, RegisterActivity.class));
        });

        initRetrofit();
        initFaceDetector();

        if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA)
                == PackageManager.PERMISSION_GRANTED) {
            startCamera();
        } else {
            ActivityCompat.requestPermissions(this,
                    new String[]{Manifest.permission.CAMERA}, 101);
        }
    }

    private void initRetrofit() {
        OkHttpClient client = new OkHttpClient.Builder()
                .connectTimeout(60, java.util.concurrent.TimeUnit.SECONDS)
                .readTimeout(60, java.util.concurrent.TimeUnit.SECONDS)
                .writeTimeout(60, java.util.concurrent.TimeUnit.SECONDS)
                .build();

        Retrofit retrofit = new Retrofit.Builder()
                // Use 10.0.2.2 for Android Emulator connecting to localhost backend
                .baseUrl("http://10.0.2.2:5000/")
                .client(client)
                .addConverterFactory(GsonConverterFactory.create())
                .build();

        apiService = retrofit.create(ApiService.class);
    }

    private void initFaceDetector() {
        FaceDetectorOptions options =
                new FaceDetectorOptions.Builder()
                        .setPerformanceMode(FaceDetectorOptions.PERFORMANCE_MODE_FAST)
                        .setClassificationMode(FaceDetectorOptions.CLASSIFICATION_MODE_ALL)
                        .build();

        detector = FaceDetection.getClient(options);
    }

    private void startCamera() {
        ListenableFuture<ProcessCameraProvider> future =
                ProcessCameraProvider.getInstance(this);

        future.addListener(() -> {
            try {
                ProcessCameraProvider provider = future.get();

                Preview preview = new Preview.Builder().build();
                preview.setSurfaceProvider(previewView.getSurfaceProvider());

                ImageCapture imageCapture = new ImageCapture.Builder()
                        .setCaptureMode(ImageCapture.CAPTURE_MODE_MINIMIZE_LATENCY)
                        .build();

                ImageAnalysis analysis = new ImageAnalysis.Builder()
                        .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
                        .build();

                analysis.setAnalyzer(
                        Executors.newSingleThreadExecutor(),
                        imageProxy -> detectBlink(imageProxy, imageCapture)
                );

                provider.unbindAll();
                provider.bindToLifecycle(
                        this,
                        CameraSelector.DEFAULT_FRONT_CAMERA,
                        preview,
                        imageCapture,
                        analysis
                );

            } catch (Exception e) {
                e.printStackTrace();
            }
        }, ContextCompat.getMainExecutor(this));
    }

    private void detectBlink(ImageProxy imageProxy, ImageCapture imageCapture) {
        long now = System.currentTimeMillis();

        // EARLY EXIT: If we are already processing a photo or are in cooldown, drop the frame immediately.
        // This saves immense CPU and memory resources.
        if (isProcessing || (now - lastScanTime < SCAN_COOLDOWN)) {
            imageProxy.close();
            return;
        }

        Image mediaImage = imageProxy.getImage();

        if (mediaImage != null) {
            InputImage image = InputImage.fromMediaImage(
                    mediaImage,
                    imageProxy.getImageInfo().getRotationDegrees()
            );

            detector.process(image)
                    .addOnSuccessListener(faces -> {
                        for (Face face : faces) {
                            Float leftEye = face.getLeftEyeOpenProbability();
                            Float rightEye = face.getRightEyeOpenProbability();

                            if (leftEye != null && rightEye != null) {
                                // Detect closed eyes (Blink)
                                if (leftEye < 0.4 && rightEye < 0.4) {
                                    blinkDetected = true;
                                }

                                // Detect eyes open AFTER a blink
                                if (blinkDetected && leftEye > 0.8 && rightEye > 0.8 && !isProcessing) {

                                    isProcessing = true;
                                    lastScanTime = now;

                                    runOnUiThread(() -> {
                                        txtResult.setText(" BLinking Detected");
                                        txtResult.setTextColor(ContextCompat.getColor(this, android.R.color.black));
                                    });

                                    takePhoto(imageCapture);
                                }
                            }
                        }
                        imageProxy.close();
                    })
                    .addOnFailureListener(e -> imageProxy.close());
        } else {
            imageProxy.close();
        }
    }

    private void takePhoto(ImageCapture imageCapture) {
        File file = new File(getCacheDir(), "face_" + System.currentTimeMillis() + ".jpg");

        imageCapture.takePicture(
                new ImageCapture.OutputFileOptions.Builder(file).build(),
                Executors.newSingleThreadExecutor(),
                new ImageCapture.OnImageSavedCallback() {

                    @Override
                    public void onImageSaved(@NonNull ImageCapture.OutputFileResults result) {
                        uploadImage(file);
                    }

                    @Override
                    public void onError(@NonNull ImageCaptureException e) {
                        isProcessing = false;
                        runOnUiThread(() -> {
                            txtResult.setText(" Camera Error. Try Again.");
                            txtResult.setTextColor(ContextCompat.getColor(MainActivity.this, android.R.color.holo_red_dark));
                        });
                    }
                }
        );
    }

    private void uploadImage(File file) {
        runOnUiThread(() -> {
            txtResult.setText("⏳ Verifying The Face ...");
            txtResult.setTextColor(ContextCompat.getColor(this, android.R.color.black));
        });

        RequestBody requestFile =
                RequestBody.create(MediaType.parse("image/jpeg"), file);

        MultipartBody.Part body =
                MultipartBody.Part.createFormData("image", file.getName(), requestFile);

        apiService.recognizeFace(body).enqueue(new Callback<ApiResponse>() {

            @Override
            public void onResponse(@NonNull Call<ApiResponse> call, @NonNull Response<ApiResponse> response) {
                runOnUiThread(() -> {
                    if (response.isSuccessful() && response.body() != null) {
                        ApiResponse result = response.body();

                        String status = result.getStatus() != null ? result.getStatus().toLowerCase() : "error";
                        String name = result.getEmployeeName() != null ? result.getEmployeeName() : "";
                        String message = result.getMessage() != null ? result.getMessage() : "Unknown status";

                        if (status.equals("success")) {
                            txtResult.setText("✅ " + message + "\n" + name);
                            txtResult.setTextColor(ContextCompat.getColor(MainActivity.this, android.R.color.holo_green_dark));
                            resetLock(3000);

                        } else if (status.equals("already_marked")) {
                            txtResult.setText("⚠️ " + message + "\n" + name);
                            txtResult.setTextColor(ContextCompat.getColor(MainActivity.this, android.R.color.holo_orange_dark));
                            resetLock(4000); // Give them slightly longer to read the warning

                        } else {
                            txtResult.setText("❌ " + message);
                            txtResult.setTextColor(ContextCompat.getColor(MainActivity.this, android.R.color.holo_red_dark));
                            resetLock(2500);
                        }

                    } else {
                        txtResult.setText("❌ Server Error");
                        txtResult.setTextColor(ContextCompat.getColor(MainActivity.this, android.R.color.holo_red_dark));
                        resetLock(2000);
                    }
                });
            }

            @Override
            public void onFailure(@NonNull Call<ApiResponse> call, @NonNull Throwable t) {
                runOnUiThread(() -> {
                    txtResult.setText("❌ Connection Failed");
                    txtResult.setTextColor(ContextCompat.getColor(MainActivity.this, android.R.color.holo_red_dark));
                    resetLock(2000);
                });
            }
        });
    }

    private void resetLock(int delay) {
        new Handler(Looper.getMainLooper()).postDelayed(() -> {

            // Clean up cache to prevent the phone's storage from filling up with face images
            File cacheDir = getCacheDir();
            File[] files = cacheDir.listFiles((dir, name) -> name.startsWith("face_") && name.endsWith(".jpg"));
            if (files != null) {
                for (File file : files) {
                    file.delete();
                }
            }

            // Reset UI and State
            txtResult.setText("👤 Ready for next scan...");
            txtResult.setTextColor(ContextCompat.getColor(this, android.R.color.black));

            blinkDetected = false;
            isProcessing = false;

        }, delay);
    }
}