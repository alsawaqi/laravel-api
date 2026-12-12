<?php

namespace Tests\Unit\Notifications;

use Illuminate\Support\Facades\DB;

trait CreatesOrderAudience
{
    private function createOrderAudience(): void
    {
        DB::statement('CREATE TABLE Secx_Admin_User_Master_T (id INTEGER PRIMARY KEY, No_Login INTEGER NULL)');
        DB::statement('CREATE TABLE Security_Permissions_T (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE Security_Roles_T (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE Security_Model_Has_Permissions_T (model_type TEXT, model_id INTEGER, permission_id INTEGER)');
        DB::statement('CREATE TABLE Security_Model_Has_Roles_T (model_type TEXT, model_id INTEGER, role_id INTEGER)');
        DB::statement('CREATE TABLE Security_Role_Has_Permissions_T (role_id INTEGER, permission_id INTEGER)');
        DB::statement('CREATE TABLE Conx_Notification_Devices_T (User_Id INTEGER, Beams_Device_Id TEXT, Is_Enabled INTEGER)');
        DB::statement('INSERT INTO Secx_Admin_User_Master_T VALUES (1,0),(2,NULL),(3,0),(4,1),(5,0),(6,0)');
        DB::statement("INSERT INTO Security_Permissions_T VALUES (1,'orders placed'),(2,'order delivery'),(3,'order pickup')");
        DB::statement('INSERT INTO Security_Roles_T VALUES (10),(11)');
        DB::statement('INSERT INTO Security_Role_Has_Permissions_T VALUES (10,1),(11,3)');
        DB::statement("INSERT INTO Security_Model_Has_Roles_T VALUES ('App\\Models\\User',2,10),('App\\Models\\User',4,10),('App\\Models\\User',5,11),('App\\Models\\Customer',6,10)");
        DB::statement("INSERT INTO Security_Model_Has_Permissions_T VALUES ('App\\Models\\User',2,2),('App\\Models\\User',3,2),('App\\Models\\Vendor',1,1)");
    }
}
