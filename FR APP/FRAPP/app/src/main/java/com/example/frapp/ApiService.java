package com.example.frapp;
import okhttp3.MultipartBody;
import okhttp3.ResponseBody;
import retrofit2.Call;
import retrofit2.http.Multipart;
import retrofit2.http.POST;
import retrofit2.http.Part;
import okhttp3.RequestBody;
public interface ApiService {

    @Multipart
    @POST("recognize")
    Call<ApiResponse> recognizeFace(
            @Part MultipartBody.Part image
    );
    @Multipart
    @POST("register")
    Call<ResponseBody> registerUser(
            @Part("employee_code") RequestBody employeeCode,
            @Part MultipartBody.Part image
    );
}