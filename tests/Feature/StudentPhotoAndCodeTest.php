<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Tests\TestCase;

class StudentPhotoAndCodeTest extends TestCase
{
    public function test_photo_url_uses_the_users_profile_photo(): void
    {
        $user = new User(['profile_photo' => 'profile-photos/a.jpg']);
        $s = new Student();
        $s->setRelation('user', $user);

        $this->assertStringEndsWith('/storage/profile-photos/a.jpg', $s->photo_url);
        $this->assertNull((new Student())->setRelation('user', new User())->photo_url);
    }

    public function test_avatar_component_shows_photo_or_initial(): void
    {
        $s = new Student(['first_name' => 'Maria']);
        $s->setRelation('user', new User(['profile_photo' => 'profile-photos/a.jpg']));
        $this->assertStringContainsString('<img', (string) $this->blade('<x-student-avatar :student="$s" />', ['s' => $s]));

        $s2 = new Student(['first_name' => 'Maria']);
        $s2->setRelation('user', new User());
        $this->assertStringContainsString('M', (string) $this->blade('<x-student-avatar :student="$s" />', ['s' => $s2]));
    }
}
