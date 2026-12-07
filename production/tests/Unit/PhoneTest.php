<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_every_usual_way_of_typing_a_bangladesh_mobile_becomes_01xxxxxxxxx(): void
    {
        foreach (['01997509956', '+8801997509956', '8801997509956', '008801997509956', '+88 01997 509956', '+88-01997-509956', ' 01997-509956 ', '1997509956', '+880 1997509956', '+88001997509956', '(+88) 01997.509956', '০১৯৯৭৫০৯৯৫৬', "\t+8801997509956\n"] as $in) {
            $this->assertSame('01997509956', Phone::normalize($in), $in);
        }
    }

    public function test_things_that_cannot_be_a_bangladesh_mobile_are_refused(): void
    {
        foreach (['', null, 'abc', '123', '0199750995', '019975099567', '01097509956', '01297509956', '+8801097509956', '+9199975099561', '+4407911123456', '+88019975099', '8801997509956789'] as $in) {
            $this->assertNull(Phone::normalize($in), (string) $in);
        }
    }
}
