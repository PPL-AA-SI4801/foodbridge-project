<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Models\User;
use App\Support\PageTitle;
use PHPUnit\Framework\TestCase;

class PageTitleTest extends TestCase
{
    public function test_appends_role_suffix(): void
    {
        $this->assertSame('Klaim Saya - Penerima', PageTitle::make('Klaim Saya', $this->user(Role::Penerima)));
        $this->assertSame('Klaim Saya - Donor', PageTitle::make('Klaim Saya', $this->user(Role::Donor)));
        $this->assertSame('Dashboard - Admin', PageTitle::make('Dashboard', $this->user(Role::Administrator)));
    }

    public function test_without_role_returns_plain_title(): void
    {
        $this->assertSame('Klaim Saya', PageTitle::make('Klaim Saya', new User()));
        $this->assertSame('Klaim Saya', PageTitle::make('Klaim Saya', null));
    }

    public function test_does_not_duplicate_suffix(): void
    {
        $this->assertSame(
            'Klaim Saya - Penerima',
            PageTitle::make('Klaim Saya - Penerima', $this->user(Role::Penerima))
        );
    }

    public function test_blank_page_falls_back_to_greeting(): void
    {
        $this->assertSame('Selamat Datang, Penerima 👋', PageTitle::make(null, $this->user(Role::Penerima)));
        $this->assertNull(PageTitle::make(null, new User()));
    }

    private function user(Role $role): User
    {
        return tap(new User(), fn (User $user) => $user->setAttribute('role', $role));
    }
}
