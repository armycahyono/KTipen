<?php

namespace App\Modules\Sales\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RestaurantTableSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Meja 01','section'=>'Lantai 1 - Indoor','capacity'=>4,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Meja 02','section'=>'Lantai 1 - Indoor','capacity'=>4,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Meja 03','section'=>'Lantai 1 - Indoor','capacity'=>2,'status'=>'occupied','customer_name'=>'Bpk. Hendra','created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Meja 04','section'=>'Lantai 1 - Indoor','capacity'=>6,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Meja 05','section'=>'Lantai 2 - AC Lounge','capacity'=>4,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Meja 06','section'=>'Lantai 2 - AC Lounge','capacity'=>4,'status'=>'reserved','customer_name'=>'Ibu Ratna Dewi (19:00)','created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'VIP 01','section'=>'Lantai 2 - AC Lounge','capacity'=>10,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Teras 01','section'=>'Outdoor & Smoking','capacity'=>2,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Teras 02','section'=>'Outdoor & Smoking','capacity'=>4,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
            ['tenant_id'=>1,'branch_id'=>1,'table_number'=>'Teras 03','section'=>'Outdoor & Smoking','capacity'=>4,'status'=>'available','customer_name'=>null,'created_at'=>now(),'updated_at'=>now()],
        ];

        DB::table('restaurant_tables')->insertOrIgnore($data);
    }
}
