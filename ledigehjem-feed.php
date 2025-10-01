<?php

// Generate LedigeHjem JSON feed
function generateLedigeHjemJSON() {
  
    // WordPress query for custom post type 'properties'
    $args = array(
        'post_type'      => 'property',
        'posts_per_page' => -1,
        'post_status'    => array('publish'),
        'tax_query' => array(
            'taxonomy' => 'property-status',
            'terms'    => 'til-leje',
            'field'    => 'slug',
        ),
    );

    $query = new WP_Query($args);

    $properties = [];

    if ($query->have_posts()) :
        while ($query->have_posts()) : $query->the_post();

            // Address
            $adresse = get_post_meta(get_the_ID(), 'REAL_HOMES_property_address', true);
            $adresse = str_replace(array('LEJL','lejl','SAL','sal','NR','nr','DØR','dør','KLD','kld'), '', $adresse);

            // Validate address with DAWA
            $dawa_api_url = "https://dawa.aws.dk/adresser?q=" . urlencode($adresse);
            $response     = file_get_contents($dawa_api_url);
            $data         = json_decode($response, true);
            if (empty($data)) {
                continue;
            }

            // Housenumber and letter
            $husnummer = $data[0]['adgangsadresse']['husnr'];
            $bogstav   = null;
            if (preg_match('/^(\d+)([A-Za-z]+)$/', $husnummer, $matches)) {
                $husnummer = $matches[1];
                $bogstav   = $matches[2];
            }

            $vejnavn    = $data[0]['adgangsadresse']['vejstykke']['navn'];
            $etage      = $data[0]['etage'];
            $dør        = $data[0]['dør'];
            $postnummer = $data[0]['adgangsadresse']['postnummer']['nr'];
            $city       = $data[0]['adgangsadresse']['postnummer']['navn'];

            // Features (taxonomy)
            $feature_terms = get_the_terms(get_the_ID(), 'property-feature');
            $features = [
                "Share"          => false,
                "SeniorFriendly" => false,
                "Balcony"        => false,
                "Elevator"       => false,
                "Pets"           => false,
                "Parking"        => false,
                "StudyFriendly"  => false,
            ];

            if ($feature_terms) {
                foreach ($feature_terms as $value) {
                    if ($value->name == 'Delevenlig') $features["Share"] = true;
                    if ($value->name == 'Seniorvenlig') $features["SeniorFriendly"] = true;
                    if ($value->name == 'Terrasse/Altan' || $value->name == 'Egen have' || $value->name == 'Have') $features["Balcony"] = true;
                    if ($value->name == 'Elevator') $features["Elevator"] = true;
                    if ($value->name == 'Husdyr tilladt') $features["Pets"] = true;
                    if ($value->name == 'Parkering' || $value->name == 'Egen parkering' || $value->name == 'Carport') $features["Parking"] = true;
                    if ($value->name == 'Studievenlig') $features["StudyFriendly"] = true;
                }
            }

            // Property meta
            $journalnummer   = get_post_meta(get_the_ID(), 'REAL_HOMES_property_id', true);
            $husleje         = intval(get_post_meta(get_the_ID(),'REAL_HOMES_property_price', true));
            $indskud         = preg_replace('/[^0-9]/', '', get_post_meta(get_the_ID(), 'REAL_HOMES_property_deposit', true));
            $kvm             = get_post_meta(get_the_ID(), 'REAL_HOMES_property_size', true);
            $antalværelser   = get_post_meta(get_the_ID(), 'REAL_HOMES_rooms', true);
            $overskrift      = get_post_meta(get_the_ID(), 'REAL_HOMES_headline', true);
            $beskrivelse     = get_post_meta(get_the_ID(), 'REAL_HOMES_description', true);

            // Images
            $billeder   = get_post_meta(get_the_ID(), 'REAL_HOMES_property_images', false);
            $image_urls = [];
            if ($billeder) {
                foreach ($billeder as $img_id) {
                    $image_urls[] = wp_get_attachment_url($img_id);
                }
            }

            // Video
            $video_group = get_post_meta(get_the_ID(), 'inspiry_video_group', true);
            $video_url   = '';
            if (!empty($video_group) && is_array($video_group)) {
                $first = reset($video_group);
                if (isset($first['inspiry_video_group_url'])) {
                    $video_url = $first['inspiry_video_group_url'];
                }
            }

            // Additional details
            $additional_details       = get_post_meta(get_the_ID(), 'REAL_HOMES_additional_details_list', true);
            $decode_additional_details = maybe_unserialize($additional_details);
            $depositum = $forudbetaltleje = $aconto = 0;
            if ($decode_additional_details) {
                foreach ($decode_additional_details as $item) {
                    if ($item[0] == "Aconto vand") {
                        $vand = preg_replace('/[^0-9]/', '', $item[1]);
                    } elseif ($item[0] == "Aconto varme") {
                        $varme = preg_replace('/[^0-9]/', '', $item[1]);
                    } elseif ($item[0] == "Forudbetalt leje") {
                        $forudbetaltleje = preg_replace('/[^0-9]/', '', $item[1]);
                    } elseif ($item[0] == "Depositum") {
                        $depositum = preg_replace('/[^0-9]/', '', $item[1]);
                    }
                }
            }

            // Available from date
            $date_object      = DateTime::createFromFormat('d/m/Y', get_post_meta(get_the_ID(), 'REAL_HOMES_availble_date', true));
            $overtagelsesdato = $date_object ? $date_object->format('Y-m-d') : '';

            // Status (reserved logic)
            $property_status = get_the_terms(get_the_ID(),'property-status');
            $status = "Aktiv";
            if ($property_status) {
                foreach ($property_status as $value) {
                    if ($value->slug == 'stop-for-henvendelser' || $value->slug == 'udlejet') {
                        $status = "Reserveret";
                    }
                }
            }

            // Build JSON entry
            $properties[] = [
                "Status"              => $status,
                "Street"              => $vejnavn,
                "RentalNumber"        => $husnummer,
                "RentalFloor"         => $etage,
                "RentalDoor"          => $dør,
                "City"                => $city,
                "PostalCode"          => $postnummer,
                "RentalType"          => "Privat",
                "Category"            => "lejlighed", // du kan evt. mappe taxonomy her
                "Rooms"               => (int) $antalværelser,
                "SquareMeters"        => (float) $kvm,
                "Rent"                => (float) $husleje,
                "AcWaterPrice"        => (float) $vand,
                "AcWaterIncluded"     => false,
                "AcHeatPrice"         => (float) $varme,
                "AcHeatIncluded"      => false,
                "Deposit"             => (float) $depositum,
                "PrepaidRent"         => (float) $forudbetaltleje,
                "Period"              => "Ubegrænset",
                "AvailableFrom"       => $overtagelsesdato,
                "AvailableFromSoon"   => true,
                "EnergyRating"        => "",
                "Share"               => $features["Share"],
                "SeniorFriendly"      => $features["SeniorFriendly"],
                "Balcony"             => $features["Balcony"],
                "Elevator"            => $features["Elevator"],
                "Pets"                => $features["Pets"],
                "Parking"             => $features["Parking"],
                "StudyFriendly"       => $features["StudyFriendly"],
                "Description"         => $beskrivelse,
                "ContactPerson"       => "Boligudlejnings selskab",
                "ContactMail"         => "info@boligudlejnings-selskab.dk",
                "ContactPhone"        => "88888888",
                "Contactway"          => "Direkte",
                "Images"              => $image_urls,
                "FloorPlan"           => "",
                "Video"               => $video_url,
                "ExternalRentalNumber"=> $journalnummer
            ];

        endwhile;
    endif;

    // Save JSON file
    $json_output = json_encode($properties, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $file_path   = '/var/www/user/public_html/ledigehjem/feed.json';
    file_put_contents($file_path, $json_output);

    wp_reset_postdata();
}


// Generate rentals feed for Ledigehjem
function generateLedigeHjemFeedCron(){
    ob_start();
    generateLedigeHjemJSON();
    ob_end_clean();
}

// Schedule an event if it's not already scheduled
function custom_cron_job() {
  if ( ! wp_next_scheduled( 'ledigehjem_feed_hook' ) ) {
		wp_schedule_event( time(), 'twiceanhour', 'ledigehjem_feed_hook' );
	}
}

// Run feed generation every 30 min
add_action( 'ledigehjem_feed_hook', 'generateLedigeHjemFeedCron' );
