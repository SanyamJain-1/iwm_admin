<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../config/db.php';

$firstNames = [
    'Aarav', 'Ananya', 'Rohan', 'Meera', 'Kabir', 'Diya', 'Vikram', 'Priya',
    'Siddharth', 'Neha', 'Arjun', 'Kavya', 'Aditya', 'Pooja', 'Karan', 'Riya',
    'Nikhil', 'Shruti', 'Harsh', 'Sneha',
];

$lastNames = [
    'Sharma', 'Verma', 'Mehta', 'Nair', 'Singh', 'Patel', 'Iyer', 'Gupta',
    'Joshi', 'Kulkarni', 'Reddy', 'Das', 'Kapoor', 'Malhotra', 'Bhat', 'Choudhary',
];

$cities = [
    ['Delhi', 7, 101, 110001],
    ['Mumbai', 9, 201, 400001],
    ['Bengaluru', 10, 301, 560001],
    ['Jaipur', 8, 401, 302001],
    ['Pune', 9, 501, 411001],
    ['Hyderabad', 21, 601, 500001],
    ['Kochi', 12, 701, 682001],
    ['Chandigarh', 14, 801, 160017],
];

$onboardingSteps = [
    'step_1_basic_details',
    'step_2_family_info',
    'step_3_profile_photo',
    'step_4_partner_preferences',
];

$sql = "
    INSERT INTO `member_users` (
        `full_name`, `last_name`, `email`, `contact_number`, `date_of_birth`, `birth_place`,
        `alternate_number`, `gender_id`, `caste_id`, `religion_id`, `age`, `profile_image`,
        `address_line_one`, `address_line_two`, `country_id`, `state_id`, `city_id`, `pincode`,
        `user_type`, `about_me`, `user_height`, `user_weight`, `body_type`, `marital_status`,
        `is_drinking`, `is_smoking`, `disablity_type`,
        `started_registration`, `is_joined`, `on_onboarding_step`,
        `referral_code`, `fcm_token`, `admin_approved`, `date_added`, `last_seen`,
        `is_online`, `invite_referrer`, `invite_matckseeker`, `match_updated_at`
    ) VALUES (
        :full_name, :last_name, :email, :contact_number, :date_of_birth, :birth_place,
        :alternate_number, :gender_id, :caste_id, :religion_id, :age, :profile_image,
        :address_line_one, :address_line_two, :country_id, :state_id, :city_id, :pincode,
        :user_type, :about_me, :user_height, :user_weight, :body_type, :marital_status,
        :is_drinking, :is_smoking, :disablity_type,
        :started_registration, :is_joined, :on_onboarding_step,
        :referral_code, :fcm_token, :admin_approved, :date_added, :last_seen,
        :is_online, :invite_referrer, :invite_matckseeker, :match_updated_at
    )
";

$stmt = $pdo->prepare($sql);
$inserted = 0;

$pdo->beginTransaction();

try {
    for ($i = 1; $i <= 100; $i++) {
        $fullName = $firstNames[($i - 1) % count($firstNames)];
        $lastName = $lastNames[($i * 3) % count($lastNames)];
        $cityInfo = $cities[$i % count($cities)];

        $uniqueTag = time() . '_' . $i;
        $email = strtolower($fullName . '.' . $lastName . '.' . $i . '.' . time() . '@example.com');
        $contactNumber = sprintf('98%08d', 10000000 + $i);
        $alternateNumber = sprintf('97%08d', 20000000 + $i);

        $age = 24 + ($i % 14);
        $birthYear = (int) date('Y') - $age;
        $dob = sprintf('%04d-%02d-%02d', $birthYear, (($i * 2) % 12) + 1, (($i * 5) % 28) + 1);

        $genderId = ($i % 2 === 0) ? 2 : 1;
        $casteId = 100 + ($i % 15);
        $religionId = ($i % 5 === 0) ? 2 : 1;

        $stateMode = $i % 3; // 0 = joined, 1 = started_registration, 2 = on_onboarding_step
        $startedRegistration = 0;
        $isJoined = 0;
        $onOnboardingStep = null;

        if ($stateMode === 0) {
            $isJoined = 1;
        } elseif ($stateMode === 1) {
            $startedRegistration = 1;
        } else {
            $onOnboardingStep = $onboardingSteps[$i % count($onboardingSteps)];
        }

        if ($i <= 15) {
            $hoursAgo = $i * 2;
            $dateAdded = date('Y-m-d H:i:s', strtotime("-{$hoursAgo} hours"));
        } elseif ($i <= 40) {
            $daysAgo = 1 + ($i % 6);
            $dateAdded = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
        } elseif ($i <= 75) {
            $daysAgo = 8 + ($i % 18);
            $dateAdded = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
        } else {
            $daysAgo = 35 + ($i % 55);
            $dateAdded = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
        }

        $adminApproved = ($isJoined === 1 && $i % 4 !== 0) ? 1 : 0;
        $isOnline = ($i % 10 === 0) ? 1 : 0;

        $stmt->execute([
            ':full_name'            => $fullName,
            ':last_name'            => $lastName,
            ':email'                => $email,
            ':contact_number'       => $contactNumber,
            ':date_of_birth'        => $dob,
            ':birth_place'          => $cityInfo[0],
            ':alternate_number'     => $alternateNumber,
            ':gender_id'            => $genderId,
            ':caste_id'             => $casteId,
            ':religion_id'          => $religionId,
            ':age'                  => (string) $age,
            ':profile_image'        => null,
            ':address_line_one'     => 'House ' . (10 + $i) . ', ' . $cityInfo[0] . ' Main Road',
            ':address_line_two'     => 'Sector ' . (($i % 20) + 1),
            ':country_id'           => 1,
            ':state_id'             => $cityInfo[1],
            ':city_id'              => $cityInfo[2],
            ':pincode'              => $cityInfo[3] + ($i % 50),
            ':user_type'            => ($i % 6 === 0) ? 2 : 1,
            ':about_me'             => 'Sample member profile #' . $i . ' from ' . $cityInfo[0] . '.',
            ':user_height'          => ($genderId === 1) ? '5ft 9in' : '5ft 4in',
            ':user_weight'          => ($genderId === 1) ? '74kg' : '56kg',
            ':body_type'            => ($i % 3) + 1,
            ':marital_status'       => ($i % 7 === 0) ? 2 : 1,
            ':is_drinking'          => 0,
            ':is_smoking'           => 0,
            ':disablity_type'       => 0,
            ':started_registration' => $startedRegistration,
            ':is_joined'            => $isJoined,
            ':on_onboarding_step'   => $onOnboardingStep,
            ':referral_code'        => 'REF_' . $uniqueTag,
            ':fcm_token'            => 'fcm_' . $uniqueTag,
            ':admin_approved'       => $adminApproved,
            ':date_added'           => $dateAdded,
            ':last_seen'            => $dateAdded,
            ':is_online'            => $isOnline,
            ':invite_referrer'      => ($i % 2 === 0) ? 1 : 0,
            ':invite_matckseeker'   => ($i % 3 === 0) ? 1 : 0,
            ':match_updated_at'     => ($isJoined === 1) ? $dateAdded : null,
        ]);

        $inserted++;
    }

    $pdo->commit();
    echo "Successfully inserted {$inserted} dummy rows into auth_admin.member_users.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}
