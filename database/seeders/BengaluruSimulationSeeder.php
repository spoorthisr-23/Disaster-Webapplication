<?php

namespace Database\Seeders;

use App\Models\CampInventory;
use App\Models\EmergencyRequest;
use App\Models\EmergencyRequestStatusHistory;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\GeoDistance;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Idempotent demonstration seeder for the Eastern Bengaluru Corridor Simulation.
 *
 * IMPORTANT: Uses proposed corridor simulation coordinates for demonstration and testing only.
 * Never modifies or overwrites unrelated real relief camps, requests, or volunteer accounts.
 */
class BengaluruSimulationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $org = Organization::find(1) ?? Organization::firstOrCreate(
                ['registration_number' => 'NGO-2026-RED-CROSS'],
                [
                    'name' => 'International Red Cross Relief Hub',
                    'type' => 'ngo',
                    'email' => 'contact@redcross-relief.org',
                    'phone' => '+91-9876543210',
                    'area' => 'Eastern Coastal District',
                    'status' => 'active',
                    'description' => 'Primary relief organization.',
                ]
            );

            // 1. Ensure baseline resources exist in Org inventory for CampInventory allocation
            $waterRes = Resource::firstOrCreate(
                ['item_name' => 'Drinking Water Pack (10L)'],
                [
                    'organization_id' => $org->id,
                    'category' => 'Water & Hydration',
                    'quantity_available' => 2800,
                    'unit' => 'packs',
                    'warehouse_location' => 'Central Depot A',
                    'last_updated' => now(),
                ]
            );
            $foodRes = Resource::firstOrCreate(
                ['item_name' => 'Ready-to-Eat MRE Emergency Rations'],
                [
                    'organization_id' => $org->id,
                    'category' => 'Food & Nutrition',
                    'quantity_available' => 4200,
                    'unit' => 'meals',
                    'warehouse_location' => 'Central Depot A',
                    'last_updated' => now(),
                ]
            );
            $medicalRes = Resource::firstOrCreate(
                ['item_name' => 'Comprehensive Trauma First Aid Kit'],
                [
                    'organization_id' => $org->id,
                    'category' => 'Medical Supplies',
                    'quantity_available' => 550,
                    'unit' => 'kits',
                    'warehouse_location' => 'Medical Depot B',
                    'last_updated' => now(),
                ]
            );

            // 2. Three operational relief camps (proposed demonstration coordinates)
            $campSpecs = [
                [
                    'code' => 'CAMP-01',
                    'shelter_name' => 'Kadugodi Corridor Relief Camp [SIM]',
                    'area' => 'Kadugodi',
                    'address' => 'Simulation Site CAMP-01 — Kadugodi Sector, Bengaluru (Demo Data)',
                    'latitude' => 12.997000,
                    'longitude' => 77.755000,
                    'capacity' => 150,
                    'current_occupancy' => 45,
                    'status' => 'OPEN',
                    'admin_email' => 'sim.camp01@disaster-relief.org',
                    'admin_name' => 'Sim Camp Admin - Kadugodi (CAMP-01)',
                ],
                [
                    'code' => 'CAMP-02',
                    'shelter_name' => 'Hoodi Corridor Relief Camp [SIM]',
                    'area' => 'Hoodi',
                    'address' => 'Simulation Site CAMP-02 — Hoodi Junction, Bengaluru (Demo Data)',
                    'latitude' => 12.991000,
                    'longitude' => 77.710000,
                    'capacity' => 120,
                    'current_occupancy' => 30,
                    'status' => 'OPEN',
                    'admin_email' => 'sim.camp02@disaster-relief.org',
                    'admin_name' => 'Sim Camp Admin - Hoodi (CAMP-02)',
                ],
                [
                    'code' => 'CAMP-03',
                    'shelter_name' => 'Varthur Corridor Relief Camp [SIM]',
                    'area' => 'Varthur',
                    'address' => 'Simulation Site CAMP-03 — Varthur Lakefront, Bengaluru (Demo Data)',
                    'latitude' => 12.945000,
                    'longitude' => 77.746000,
                    'capacity' => 100,
                    'current_occupancy' => 25,
                    'status' => 'OPEN',
                    'admin_email' => 'sim.camp03@disaster-relief.org',
                    'admin_name' => 'Sim Camp Admin - Varthur (CAMP-03)',
                ],
            ];

            /** @var array<string, Shelter> $campsByCode */
            $campsByCode = [];
            foreach ($campSpecs as $spec) {
                $camp = Shelter::firstOrCreate(
                    ['simulation_code' => $spec['code']],
                    [
                        'shelter_name' => $spec['shelter_name'],
                        'camp_type' => 'relief_camp',
                        'area' => $spec['area'],
                        'address' => $spec['address'],
                        'latitude' => $spec['latitude'],
                        'longitude' => $spec['longitude'],
                        'capacity' => $spec['capacity'],
                        'current_occupancy' => $spec['current_occupancy'],
                        'status' => $spec['status'],
                        'is_simulation' => true,
                        'has_food' => true,
                        'has_water' => true,
                        'has_medical' => true,
                        'organization_id' => $org->id,
                        'contact_person' => $spec['admin_name'],
                        'contact_phone' => '+91-80-4000-' . substr($spec['code'], -2) . '00',
                    ]
                );
                $campsByCode[$spec['code']] = $camp;

                // Ensure CampInventory stock for Phase 6 collection calculations
                foreach ([
                    [$waterRes->resource_id, 120],
                    [$foodRes->resource_id, 100],
                    [$medicalRes->resource_id, 60],
                ] as [$resId, $qty]) {
                    CampInventory::firstOrCreate(
                        ['shelter_id' => $camp->shelter_id, 'resource_id' => $resId],
                        ['quantity' => $qty]
                    );
                }

                // Provision dedicated Camp Admin account per simulation camp
                User::firstOrCreate(
                    ['email' => $spec['admin_email']],
                    [
                        'name' => $spec['admin_name'],
                        'password' => Hash::make('SimCamp@123'),
                        'role' => 'camp_admin',
                        'organization_id' => $org->id,
                        'shelter_id' => $camp->shelter_id,
                        'is_active' => true,
                    ]
                );
            }

            // 3. Five demonstration SOS requests across Eastern Bengaluru Corridor (proposed coordinates)
            $sosSpecs = [
                [
                    'code' => 'SOS-001',
                    'request_number' => 'DMS-SIM-SOS-001',
                    'client_message_id' => 'sim-blr-sos-001',
                    'locality' => 'Whitefield',
                    'latitude' => 12.969800,
                    'longitude' => 77.749900,
                    'camp_code' => 'CAMP-01',
                    'emergency_type' => 'Medical & Water Emergency',
                    'priority' => 'critical',
                    'people_affected' => 12,
                    'required_resources' => ['medical', 'water'],
                    'description' => '[SIMULATION DATA] Multi-need SOS in Whitefield corridor requiring both medical assistance and drinking water.',
                ],
                [
                    'code' => 'SOS-002',
                    'request_number' => 'DMS-SIM-SOS-002',
                    'client_message_id' => 'sim-blr-sos-002',
                    'locality' => 'Kadugodi',
                    'latitude' => 12.995500,
                    'longitude' => 77.759000,
                    'camp_code' => 'CAMP-01',
                    'emergency_type' => 'Rescue & Flood Evacuation',
                    'priority' => 'critical',
                    'people_affected' => 8,
                    'required_resources' => ['rescue', 'water'],
                    'description' => '[SIMULATION DATA] Stranded commuters near Kadugodi corridor requiring immediate rescue assistance.',
                ],
                [
                    'code' => 'SOS-003',
                    'request_number' => 'DMS-SIM-SOS-003',
                    'client_message_id' => 'sim-blr-sos-003',
                    'locality' => 'Hoodi',
                    'latitude' => 12.992200,
                    'longitude' => 77.714500,
                    'camp_code' => 'CAMP-02',
                    'emergency_type' => 'Structural Rescue',
                    'priority' => 'high',
                    'people_affected' => 6,
                    'required_resources' => ['rescue'],
                    'description' => '[SIMULATION DATA] Low-lying residential block in Hoodi requiring rescue extraction team.',
                ],
                [
                    'code' => 'SOS-004',
                    'request_number' => 'DMS-SIM-SOS-004',
                    'client_message_id' => 'sim-blr-sos-004',
                    'locality' => 'Brookefield',
                    'latitude' => 12.965500,
                    'longitude' => 77.718500,
                    'camp_code' => 'CAMP-02',
                    'emergency_type' => 'Medical Triage',
                    'priority' => 'high',
                    'people_affected' => 5,
                    'required_resources' => ['medical'],
                    'description' => '[SIMULATION DATA] Injured residents at Brookefield corridor requiring emergency medical triage.',
                ],
                [
                    'code' => 'SOS-005',
                    'request_number' => 'DMS-SIM-SOS-005',
                    'client_message_id' => 'sim-blr-sos-005',
                    'locality' => 'Varthur',
                    'latitude' => 12.942500,
                    'longitude' => 77.749500,
                    'camp_code' => 'CAMP-03',
                    'emergency_type' => 'Flood Evacuation & Food',
                    'priority' => 'critical',
                    'people_affected' => 10,
                    'required_resources' => ['rescue', 'food'],
                    'description' => '[SIMULATION DATA] Rising lake runoff near Varthur corridor requiring swift rescue and food rations.',
                ],
            ];

            foreach ($sosSpecs as $spec) {
                $camp = $campsByCode[$spec['camp_code']];
                $distKm = GeoDistance::haversineKm(
                    $spec['latitude'],
                    $spec['longitude'],
                    (float) $camp->latitude,
                    (float) $camp->longitude
                );

                $sos = EmergencyRequest::firstOrCreate(
                    ['simulation_code' => $spec['code']],
                    [
                        'request_number' => $spec['request_number'],
                        'client_message_id' => $spec['client_message_id'],
                        'request_type' => 'SOS',
                        'emergency_type' => $spec['emergency_type'],
                        'description' => $spec['description'],
                        'required_resources' => $spec['required_resources'],
                        'location_name' => $spec['locality'] . ' (Proposed Simulation Point)',
                        'latitude' => $spec['latitude'],
                        'longitude' => $spec['longitude'],
                        'shelter_id' => $camp->shelter_id,
                        'camp_distance_km' => $distKm,
                        'organization_id' => $org->id,
                        'people_affected' => $spec['people_affected'],
                        'priority' => $spec['priority'],
                        'status' => 'pending',
                        'source' => 'simulation',
                        'is_simulation' => true,
                        'captured_at' => now(),
                        'received_at' => now(),
                    ]
                );

                if ($sos->wasRecentlyCreated) {
                    EmergencyRequestStatusHistory::create([
                        'emergency_request_id' => $sos->id,
                        'from_status' => null,
                        'to_status' => 'pending',
                        'note' => "Simulation SOS {$spec['code']} seeded in {$spec['locality']} and linked to {$spec['camp_code']}.",
                        'changed_at' => now(),
                    ]);
                }
            }

            // 4. Nine active/available simulation volunteers (VOL-001 through VOL-009).
            // NOTE: VOL-010 is intentionally NOT invented or created per Phase 2/5 verification rules.
            $volunteerSpecs = [
                [
                    'code' => 'VOL-001',
                    'name' => 'Arjun Menon [SIM]',
                    'email' => 'sim.vol001@disaster-relief.org',
                    'phone' => '+91-9900100001',
                    'locality' => 'KR Puram',
                    'latitude' => 13.001200,
                    'longitude' => 77.696000,
                    'camp_code' => 'CAMP-02',
                    'skills' => 'Search & Rescue, Boat Operations, Water Distribution',
                    'experience_years' => 5,
                ],
                [
                    'code' => 'VOL-002',
                    'name' => 'Priya Nair [SIM]',
                    'email' => 'sim.vol002@disaster-relief.org',
                    'phone' => '+91-9900100002',
                    'locality' => 'Hoodi',
                    'latitude' => 12.991800,
                    'longitude' => 77.712500,
                    'camp_code' => 'CAMP-02',
                    'skills' => 'Rescue, Flood Evacuation, First Aid',
                    'experience_years' => 6,
                ],
                [
                    'code' => 'VOL-003',
                    'name' => 'Dr. Kavya Rao [SIM]',
                    'email' => 'sim.vol003@disaster-relief.org',
                    'phone' => '+91-9900100003',
                    'locality' => 'Kadugodi',
                    'latitude' => 12.996000,
                    'longitude' => 77.752000,
                    'camp_code' => 'CAMP-01',
                    'skills' => 'Medical, Emergency Triage, Rescue, First Aid',
                    'experience_years' => 8,
                ],
                [
                    'code' => 'VOL-004',
                    'name' => 'Vikram Shetty [SIM]',
                    'email' => 'sim.vol004@disaster-relief.org',
                    'phone' => '+91-9900100004',
                    'locality' => 'Whitefield',
                    'latitude' => 12.971500,
                    'longitude' => 77.748000,
                    'camp_code' => 'CAMP-01',
                    'skills' => 'Water, Hydration Logistics, Food Supply',
                    'experience_years' => 4,
                ],
                [
                    'code' => 'VOL-005',
                    'name' => 'Dr. Sneha Kulkarni [SIM]',
                    'email' => 'sim.vol005@disaster-relief.org',
                    'phone' => '+91-9900100005',
                    'locality' => 'Brookefield',
                    'latitude' => 12.966200,
                    'longitude' => 77.719200,
                    'camp_code' => 'CAMP-02',
                    'skills' => 'Medical, Trauma Care, First Aid',
                    'experience_years' => 7,
                ],
                [
                    'code' => 'VOL-006',
                    'name' => 'Manoj Gowda [SIM]',
                    'email' => 'sim.vol006@disaster-relief.org',
                    'phone' => '+91-9900100006',
                    'locality' => 'Marathahalli',
                    'latitude' => 12.959200,
                    'longitude' => 77.701000,
                    'camp_code' => 'CAMP-02',
                    'skills' => 'Transport, Water, Logistics, Shelter',
                    'experience_years' => 5,
                ],
                [
                    'code' => 'VOL-007',
                    'name' => 'Kiran Kumar [SIM]',
                    'email' => 'sim.vol007@disaster-relief.org',
                    'phone' => '+91-9900100007',
                    'locality' => 'Varthur',
                    'latitude' => 12.943800,
                    'longitude' => 77.747800,
                    'camp_code' => 'CAMP-03',
                    'skills' => 'Rescue, Swift Water Evacuation, Food Distribution',
                    'experience_years' => 6,
                ],
                [
                    'code' => 'VOL-008',
                    'name' => 'Deepika Sharma [SIM]',
                    'email' => 'sim.vol008@disaster-relief.org',
                    'phone' => '+91-9900100008',
                    'locality' => 'Mahadevapura',
                    'latitude' => 12.987500,
                    'longitude' => 77.694500,
                    'camp_code' => 'CAMP-02',
                    'skills' => 'Medical, Paramedic, Water',
                    'experience_years' => 5,
                ],
                [
                    'code' => 'VOL-009',
                    'name' => 'Suresh Babu [SIM]',
                    'email' => 'sim.vol009@disaster-relief.org',
                    'phone' => '+91-9900100009',
                    'locality' => 'Hoodi',
                    'latitude' => 12.989500,
                    'longitude' => 77.708500,
                    'camp_code' => 'CAMP-02',
                    'skills' => 'Water, Food Distribution, Communication',
                    'experience_years' => 4,
                ],
            ];

            foreach ($volunteerSpecs as $spec) {
                $camp = $campsByCode[$spec['camp_code']];

                $existingVolunteer = Volunteer::where('volunteer_code', $spec['code'])->first();
                if ($existingVolunteer) {
                    if ($existingVolunteer->user_id && ! $existingVolunteer->user?->volunteer_id) {
                        User::where('id', $existingVolunteer->user_id)
                            ->update(['volunteer_id' => $existingVolunteer->volunteer_id]);
                    }
                    continue;
                }

                $user = User::firstOrCreate(
                    ['email' => $spec['email']],
                    [
                        'name' => $spec['name'],
                        'password' => Hash::make('SimVol@123'),
                        'role' => 'volunteer',
                        'organization_id' => $org->id,
                        'shelter_id' => $camp->shelter_id,
                        'is_active' => true,
                    ]
                );

                $volunteer = Volunteer::create([
                    'user_id' => $user->id,
                    'volunteer_code' => $spec['code'],
                    'is_simulation' => true,
                    'name' => $spec['name'],
                    'phone' => $spec['phone'],
                    'skills' => $spec['skills'],
                    'experience_years' => $spec['experience_years'],
                    'assigned_area' => $spec['locality'] . ' (Sim Corridor)',
                    'current_latitude' => $spec['latitude'],
                    'current_longitude' => $spec['longitude'],
                    'location_shared_at' => now()->subMinutes(5),
                    'organization_id' => $org->id,
                    'shelter_id' => $camp->shelter_id,
                    'is_available' => true,
                    'assignment_status' => 'available',
                    'created_at' => now(),
                ]);

                $user->update(['volunteer_id' => $volunteer->volunteer_id]);
            }
        });
    }
}
