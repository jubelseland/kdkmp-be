<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use App\Models\Province;
use App\Models\Regency;
use App\Models\District;
use App\Models\Village;
use App\Models\Cooperative;
use App\Models\PaymentMethod;

class CacheService
{
  /**
   * Cache duration in seconds (24 hours for static data)
   */
  const CACHE_DURATION = 86400;

  /**
   * Cache duration for frequently changing data (1 hour)
   */
  const SHORT_CACHE_DURATION = 3600;

  /**
   * Get all provinces with caching
   */
  public function getProvinces()
  {
    return Cache::remember('provinces', self::CACHE_DURATION, function () {
      return Province::select('id', 'name')
        ->orderBy('name')
        ->get();
    });
  }

  /**
   * Get regencies by province with caching
   */
  public function getRegenciesByProvince(int $provinceId)
  {
    return Cache::remember("regencies.province.{$provinceId}", self::CACHE_DURATION, function () use ($provinceId) {
      return Regency::select('id', 'province_id', 'name')
        ->where('province_id', $provinceId)
        ->orderBy('name')
        ->get();
    });
  }

  /**
   * Get districts by regency with caching
   */
  public function getDistrictsByRegency(int $regencyId)
  {
    return Cache::remember("districts.regency.{$regencyId}", self::CACHE_DURATION, function () use ($regencyId) {
      return District::select('id', 'regency_id', 'name')
        ->where('regency_id', $regencyId)
        ->orderBy('name')
        ->get();
    });
  }

  /**
   * Get villages by district with caching
   */
  public function getVillagesByDistrict(int $districtId)
  {
    return Cache::remember("villages.district.{$districtId}", self::CACHE_DURATION, function () use ($districtId) {
      return Village::select('id', 'district_id', 'name')
        ->where('district_id', $districtId)
        ->orderBy('name')
        ->get();
    });
  }

  /**
   * Get all cooperatives with caching
   */
  public function getCooperatives()
  {
    return Cache::remember('cooperatives', self::SHORT_CACHE_DURATION, function () {
      return Cooperative::select('id', 'name', 'code', 'address', 'phone', 'email')
        ->where('is_active', true)
        ->orderBy('name')
        ->get();
    });
  }

  /**
   * Get cooperative by ID with caching
   */
  public function getCooperativeById(int $cooperativeId)
  {
    return Cache::remember("cooperative.{$cooperativeId}", self::SHORT_CACHE_DURATION, function () use ($cooperativeId) {
      return Cooperative::with(['province', 'regency', 'district', 'village'])
        ->find($cooperativeId);
    });
  }

  /**
   * Get payment methods by cooperative with caching
   */
  public function getPaymentMethodsByCooperative(int $cooperativeId)
  {
    return Cache::remember("payment_methods.cooperative.{$cooperativeId}", self::SHORT_CACHE_DURATION, function () use ($cooperativeId) {
      return PaymentMethod::select('id', 'name', 'type', 'account_number', 'account_name', 'description', 'is_active')
        ->where('cooperative_id', $cooperativeId)
        ->where('is_active', true)
        ->orderBy('name')
        ->get();
    });
  }

  /**
   * Clear all location caches
   */
  public function clearLocationCaches(): void
  {
    Cache::forget('provinces');
    
    // Clear regencies cache (you might want to be more specific)
    $provinces = Province::pluck('id');
    foreach ($provinces as $provinceId) {
      Cache::forget("regencies.province.{$provinceId}");
    }
  }

  /**
   * Clear cooperative caches
   */
  public function clearCooperativeCaches(): void
  {
    Cache::forget('cooperatives');
    
    $cooperatives = Cooperative::pluck('id');
    foreach ($cooperatives as $cooperativeId) {
      Cache::forget("cooperative.{$cooperativeId}");
      Cache::forget("payment_methods.cooperative.{$cooperativeId}");
    }
  }

  /**
   * Clear specific cooperative cache
   */
  public function clearCooperativeCache(int $cooperativeId): void
  {
    Cache::forget("cooperative.{$cooperativeId}");
    Cache::forget("payment_methods.cooperative.{$cooperativeId}");
    Cache::forget('cooperatives');
  }

  /**
   * Clear all caches
   */
  public function clearAllCaches(): void
  {
    Cache::flush();
  }
}

