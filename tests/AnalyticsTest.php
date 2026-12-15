<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use RivianTrackr\Passkeys\Analytics;

final class AnalyticsTest extends TestCase {

	public function test_script_sends_sign_up_and_clears_its_cookie(): void {
		$js = Analytics::script_js();
		$this->assertStringContainsString( "gtag('event','sign_up',{method:'email'})", $js );
		$this->assertStringContainsString( "rtpk_ga=; Max-Age=0; path=/", $js );
		$this->assertStringNotContainsString( '</script', $js );
	}
}
