<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\State;
use Illuminate\Database\Seeder;

/**
 * Real State -> City reference data (India) for the State / City / Area dropdowns.
 * Idempotent: safe to run on any environment, any number of times:  php artisan db:seed --class=LocationSeeder
 * Areas are added per city by admins or a local data import.
 */
class LocationSeeder extends Seeder
{
    private const DATA = [
        'Andhra Pradesh' => ['Visakhapatnam', 'Vijayawada', 'Guntur', 'Tirupati', 'Nellore', 'Kurnool'],
        'Arunachal Pradesh' => ['Itanagar', 'Naharlagun'],
        'Assam' => ['Guwahati', 'Dibrugarh', 'Silchar', 'Jorhat'],
        'Bihar' => ['Patna', 'Gaya', 'Bhagalpur', 'Muzaffarpur'],
        'Chhattisgarh' => ['Raipur', 'Bhilai', 'Bilaspur', 'Korba'],
        'Goa' => ['Panaji', 'Margao', 'Vasco da Gama'],
        'Gujarat' => ['Ahmedabad', 'Surat', 'Vadodara', 'Rajkot', 'Bhavnagar', 'Jamnagar', 'Gandhinagar', 'Junagadh', 'Anand', 'Nadiad', 'Mehsana', 'Morbi', 'Bharuch', 'Navsari', 'Vapi', 'Porbandar', 'Palanpur', 'Bhuj'],
        'Haryana' => ['Gurugram', 'Faridabad', 'Panipat', 'Ambala', 'Hisar', 'Karnal'],
        'Himachal Pradesh' => ['Shimla', 'Dharamshala', 'Solan', 'Mandi'],
        'Jharkhand' => ['Ranchi', 'Jamshedpur', 'Dhanbad', 'Bokaro Steel City'],
        'Karnataka' => ['Bengaluru', 'Mysuru', 'Hubballi', 'Mangaluru', 'Belagavi', 'Kalaburagi'],
        'Kerala' => ['Thiruvananthapuram', 'Kochi', 'Kozhikode', 'Thrissur', 'Kollam'],
        'Madhya Pradesh' => ['Bhopal', 'Indore', 'Jabalpur', 'Gwalior', 'Ujjain'],
        'Maharashtra' => ['Mumbai', 'Pune', 'Nagpur', 'Nashik', 'Thane', 'Aurangabad', 'Solapur', 'Kolhapur'],
        'Manipur' => ['Imphal'],
        'Meghalaya' => ['Shillong'],
        'Mizoram' => ['Aizawl'],
        'Nagaland' => ['Kohima', 'Dimapur'],
        'Odisha' => ['Bhubaneswar', 'Cuttack', 'Rourkela', 'Berhampur'],
        'Punjab' => ['Ludhiana', 'Amritsar', 'Jalandhar', 'Patiala', 'Mohali'],
        'Rajasthan' => ['Jaipur', 'Jodhpur', 'Udaipur', 'Kota', 'Ajmer', 'Bikaner'],
        'Sikkim' => ['Gangtok'],
        'Tamil Nadu' => ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tirunelveli'],
        'Telangana' => ['Hyderabad', 'Warangal', 'Nizamabad', 'Karimnagar'],
        'Tripura' => ['Agartala'],
        'Uttar Pradesh' => ['Lucknow', 'Kanpur', 'Varanasi', 'Agra', 'Prayagraj', 'Ghaziabad', 'Noida', 'Meerut'],
        'Uttarakhand' => ['Dehradun', 'Haridwar', 'Haldwani', 'Roorkee'],
        'West Bengal' => ['Kolkata', 'Howrah', 'Durgapur', 'Siliguri', 'Asansol'],
        'Andaman and Nicobar Islands' => ['Port Blair'],
        'Chandigarh' => ['Chandigarh'],
        'Dadra and Nagar Haveli and Daman and Diu' => ['Daman', 'Silvassa', 'Diu'],
        'Delhi' => ['New Delhi', 'Delhi'],
        'Jammu and Kashmir' => ['Srinagar', 'Jammu'],
        'Ladakh' => ['Leh', 'Kargil'],
        'Lakshadweep' => ['Kavaratti'],
        'Puducherry' => ['Puducherry'],
    ];

    public function run(): void
    {
        foreach (self::DATA as $state => $cities) {
            $s = State::firstOrCreate(['name' => $state]);
            foreach ($cities as $city) {
                City::firstOrCreate(['state_id' => $s->id, 'name' => $city]);
            }
        }
    }
}
