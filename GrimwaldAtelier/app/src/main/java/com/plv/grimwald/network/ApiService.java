package com.plv.grimwald.network;

import java.util.List;

import retrofit2.Call;
import retrofit2.http.Body;
import retrofit2.http.GET;
import retrofit2.http.POST;
import retrofit2.http.Query;

public interface ApiService {

    @POST("auth/login.php")
    Call<Models.ApiResponse<Models.LoginData>> login(@Body Models.LoginRequest body);

    @POST("auth/logout.php")
    Call<Models.ApiResponse<Object>> logout();

    @GET("items/list.php")
    Call<Models.ApiResponse<List<Models.CatalogItem>>> listItems(@Query("only_available") int onlyAvailable);

    @GET("patrons/list.php")
    Call<Models.ApiResponse<List<Models.Patron>>> listPatrons();

    @GET("rentals/list.php")
    Call<Models.ApiResponse<List<Models.RentalSummary>>> listRentals(
            @Query("today") Integer todayOnly,
            @Query("search") String search,
            @Query("from") String fromDate,
            @Query("to") String toDate
    );

    @GET("rentals/get.php")
    Call<Models.ApiResponse<Models.RentalDetail>> getRental(@Query("id") int id);

    @POST("rentals/create.php")
    Call<Models.ApiResponse<Models.RentalDetail>> createRental(@Body Models.CreateRentalRequest body);

    @POST("rentals/return.php")
    Call<Models.ApiResponse<Models.ReturnResult>> processReturn(@Body Models.ReturnRequest body);

    @POST("ml/risk.php")
    Call<Models.ApiResponse<Models.RiskData>> predictRisk(@Body Models.RiskRequest body);

    @POST("chat/ask.php")
    Call<Models.ApiResponse<Models.ChatResponse>> askAssistant(@Body Models.ChatRequest body);
}