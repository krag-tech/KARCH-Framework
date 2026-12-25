<?php

use Krag\Karch\Testing\TestCase;

class HomeTest extends TestCase
{
    public function test_the_home_page_opens(): void
    {
        $this->visit('/')->gets(200)->sees('It works');
    }
}
