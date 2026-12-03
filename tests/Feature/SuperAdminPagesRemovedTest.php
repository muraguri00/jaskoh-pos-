<?php

namespace Tests\Feature;

use Tests\TestCase;

class SuperAdminPagesRemovedTest extends TestCase
{
    public function test_super_admin_page_and_login_routes_are_not_available(): void
    {
        $this->get('/mde-control-portal')->assertNotFound();
        $this->get('/super-admin/login')->assertNotFound();
        $this->get('/super-admin')->assertNotFound();
        $this->get('/super-admin/tenants')->assertNotFound();
    }
}
