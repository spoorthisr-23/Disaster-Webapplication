<?php

namespace App\Services;

use App\Models\EmergencyRequest;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use App\Services\Routing\RoadRouteResult;
use App\Services\Routing\RoadRoutingProviderInterface;

class SimulationScenarioService
{
    private const INITIAL_SCENARIOS = [
        ['sos_code' => 'SOS-001', 'volunteer_code' => 'VOL-003', 'expected_skill' => 'medical', 'note' => 'Medical skill, nearby Whitefield/Kadugodi'],
        ['sos_code' => 'SOS-002', 'volunteer_code' => 'VOL-010', 'expected_skill' => 'rescue', 'note' => 'Verify VOL-010 existence & provide rescue alternative'],
        ['sos_code' => 'SOS-003', 'volunteer_code' => 'VOL-002', 'expected_skill' => 'rescue', 'note' => 'Rescue skill, nearby Hoodi'],
        ['sos_code' => 'SOS-004', 'volunteer_code' => 'VOL-005', 'expected_skill' => 'medical', 'note' => 'Medical skill, very close in Brookefield'],
        ['sos_code' => 'SOS-005', 'volunteer_code' => 'VOL-007', 'expected_skill' => 'rescue', 'note' => 'Rescue skill, very close in Varthur'],
    ];

    public function __construct(
        private readonly RoadRoutingProviderInterface $routingProvider,
        private readonly VolunteerVerificationService $verificationService,
        private readonly VolunteerDispatchService $dispatchService,
        private readonly NearbyVolunteerService $nearbyVolunteerService,
    ) {
    }

    /**
     * Build role-scoped Bengaluru Eastern Corridor simulation overview, markers, and pre-assignment scenario checks.
     *
     * @return array<string, mixed>
     */
    public function buildSimulationSnapshot(User $actor): array
    {
        $campsQuery = Shelter::with(['organization:id,name', 'campAdmins:id,name,email,shelter_id'])
            ->where('is_simulation', true)
            ->orderBy('simulation_code');

        $sosQuery = EmergencyRequest::with(['shelter', 'assignedVolunteer', 'assignments.volunteer'])
            ->where('is_simulation', true)
            ->orderBy('simulation_code');

        $volQuery = Volunteer::with(['user:id,name,email,is_active', 'shelter', 'organization:id,name'])
            ->where('is_simulation', true)
            ->orderBy('volunteer_code');

        $campContext = null;
        if ($actor->isCampAdmin()) {
            $campId = (int) $actor->shelter_id;
            $campContext = Shelter::find($campId);
            $campsQuery->where('shelter_id', $campId);
            $sosQuery->where('shelter_id', $campId);
        } elseif ($actor->isOrganization()) {
            $orgId = (int) $actor->organization_id;
            $campsQuery->where('organization_id', $orgId);
            $sosQuery->where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId)
                    ->orWhereHas('shelter', fn ($sq) => $sq->where('organization_id', $orgId));
            });
            $volQuery->where('organization_id', $orgId);
        }

        $camps = $campsQuery->get();
        $sosList = $sosQuery->get();

        $volunteers = $volQuery->get();
        if ($actor->isCampAdmin() && $campContext) {
            $volunteers = $volunteers
                ->filter(fn (Volunteer $v) => $this->verificationService->isVolunteerAuthorizedForCamp($v, $campContext))
                ->values();
        } elseif ($actor->isCampAdmin()) {
            $volunteers = collect();
        }

        $vol010Exists = Volunteer::where('volunteer_code', 'VOL-010')->exists();
        $freshCutoff = now()->subMinutes(max(1, (int) config('disaster.volunteer_location_freshness_minutes', 30)));

        $formattedCamps = $camps->map(fn (Shelter $c) => [
            'shelter_id' => $c->shelter_id,
            'simulation_code' => $c->simulation_code,
            'shelter_name' => $c->shelter_name,
            'area' => $c->area,
            'latitude' => $c->latitude !== null ? (float) $c->latitude : null,
            'longitude' => $c->longitude !== null ? (float) $c->longitude : null,
            'capacity' => (int) $c->capacity,
            'current_occupancy' => (int) $c->current_occupancy,
            'available_capacity' => max(0, (int) $c->capacity - (int) $c->current_occupancy),
            'status' => $c->status,
            'operational_label' => strtoupper((string) $c->status) === 'OPEN' ? 'Operational' : $c->status,
            'organization_id' => $c->organization_id,
            'organization_name' => $c->organization?->name,
            'is_simulation' => true,
        ])->values()->all();

        $formattedSos = $sosList->map(function (EmergencyRequest $s) {
            $fulfillment = $this->dispatchService->computeAssistanceFulfillment($s);

            return [
                'id' => $s->id,
                'simulation_code' => $s->simulation_code,
                'tracking_code' => $s->request_number,
                'locality' => trim(str_replace('(Proposed Simulation Point)', '', (string) ($s->location_name ?? ''))),
                'location_name' => $s->location_name,
                'latitude' => $s->latitude !== null ? (float) $s->latitude : null,
                'longitude' => $s->longitude !== null ? (float) $s->longitude : null,
                'emergency_type' => $s->emergency_type,
                'priority' => $s->priority,
                'people_affected' => (int) ($s->people_affected ?? 1),
                'required_resources' => $s->required_resources ?? [],
                'status' => $s->status,
                'shelter_id' => $s->shelter_id,
                'camp_code' => $s->shelter?->simulation_code,
                'camp_name' => $s->shelter?->shelter_name,
                'is_simulation' => true,
                'assigned_volunteers' => $s->assignments
                    ->where('assignment_type', 'emergency_request')
                    ->whereIn('status', ['assigned', 'accepted', 'in_progress', 'completed'])
                    ->map(fn ($a) => [
                        'assignment_id' => $a->id,
                        'volunteer_id' => $a->volunteer_id,
                        'volunteer_code' => $a->volunteer?->volunteer_code ?? ('VOL-' . $a->volunteer_id),
                        'name' => $a->volunteer?->name,
                        'assistance_category' => $a->assistance_category,
                        'status' => $a->status,
                    ])->values()->all(),
                'assistance_fulfillment' => $fulfillment,
            ];
        })->values()->all();

        $formattedVolunteers = $volunteers->map(function (Volunteer $v) use ($freshCutoff) {
            $hasLiveGps = $v->current_latitude !== null && $v->current_longitude !== null;
            $isFresh = $hasLiveGps && $v->location_shared_at && $v->location_shared_at->greaterThanOrEqualTo($freshCutoff);
            $effectiveLat = $isFresh ? (float) $v->current_latitude : ($v->shelter?->latitude !== null ? (float) $v->shelter->latitude : null);
            $effectiveLng = $isFresh ? (float) $v->current_longitude : ($v->shelter?->longitude !== null ? (float) $v->shelter->longitude : null);

            return [
                'volunteer_id' => $v->volunteer_id,
                'volunteer_code' => $v->volunteer_code,
                'name' => $v->name,
                'skills' => $v->skills,
                'assigned_area' => $v->assigned_area,
                'latitude' => $effectiveLat,
                'longitude' => $effectiveLng,
                'gps_source' => $isFresh ? 'live_gps' : ($effectiveLat !== null ? 'camp_fallback' : null),
                'is_available' => (bool) $v->is_available,
                'assignment_status' => $v->assignment_status,
                'shelter_id' => $v->shelter_id,
                'camp_code' => $v->shelter?->simulation_code,
                'organization_id' => $v->organization_id,
                'is_simulation' => true,
            ];
        })->values()->all();

        $sosByCode = $sosList->keyBy('simulation_code');
        $scenarioChecks = [];
        foreach (self::INITIAL_SCENARIOS as $scenario) {
            /** @var EmergencyRequest|null $sos */
            $sos = $sosByCode->get($scenario['sos_code']);
            if (! $sos) {
                continue;
            }
            $scenarioChecks[] = $this->evaluateScenarioPair($actor, $sos, $scenario['volunteer_code'], $scenario['expected_skill'], $scenario['note']);
        }

        return [
            'notice' => 'DEMONSTRATION DATA ONLY — Proposed Eastern Bengaluru Corridor coordinates are for testing and simulation, not real operational facilities.',
            'corridor_localities' => [
                'Whitefield', 'Kadugodi', 'Hoodi', 'KR Puram', 'Brookefield', 'Marathahalli', 'Varthur', 'Mahadevapura',
            ],
            'scope_role' => $actor->role,
            'vol010_investigation' => [
                'volunteer_code' => 'VOL-010',
                'exists' => $vol010Exists,
                'created_silently' => false,
                'report' => $vol010Exists
                    ? 'VOL-010 record exists in volunteers table.'
                    : 'VOL-010 does NOT exist in the database (Phase 4 simulation roster defines VOL-001 through VOL-009 only). Assignment to SOS-002 is blocked and an eligible alternative volunteer is recommended.',
            ],
            'summary' => [
                'camps_count' => count($formattedCamps),
                'total_capacity' => array_sum(array_column($formattedCamps, 'capacity')),
                'total_occupancy' => array_sum(array_column($formattedCamps, 'current_occupancy')),
                'total_available_capacity' => array_sum(array_column($formattedCamps, 'available_capacity')),
                'sos_count' => count($formattedSos),
                'volunteers_count' => count($formattedVolunteers),
            ],
            'camps' => $formattedCamps,
            'sos_requests' => $formattedSos,
            'volunteers' => $formattedVolunteers,
            'scenario_checks' => $scenarioChecks,
        ];
    }

    /**
     * Dynamically execute Phase 5's 6 pre-assignment verification checks without auto-assigning on failure.
     *
     * @return array<string, mixed>
     */
    public function evaluateScenarioPair(
        User $actor,
        EmergencyRequest $sos,
        string $volunteerCode,
        ?string $expectedSkill = null,
        ?string $scenarioNote = null
    ): array {
        $sos->loadMissing('shelter');
        $volunteer = Volunteer::with(['user', 'shelter'])->where('volunteer_code', $volunteerCode)->first();

        $checks = [
            'volunteer_exists' => $volunteer !== null,
            'active_and_available' => false,
            'skill_match' => false,
            'authorization' => false,
            'road_route_available' => false,
            'dispatch_permitted' => false,
        ];
        $failureReasons = [];
        $gpsSource = null;
        $roadDistanceKm = null;
        $etaMinutes = null;
        $routeStatus = RoadRouteResult::STATUS_UNAVAILABLE;

        if (! $volunteer) {
            $failureReasons[] = "Volunteer {$volunteerCode} does not exist in database.";
        } else {
            $isActive = ! $volunteer->user || $volunteer->user->is_active !== false;
            $hasBusyRescue = VolunteerAssignment::where('volunteer_id', $volunteer->volunteer_id)
                ->where('assignment_type', 'emergency_request')
                ->whereIn('status', ['assigned', 'accepted', 'in_progress'])
                ->exists();
            $checks['active_and_available'] = $isActive && (bool) $volunteer->is_available && ! $hasBusyRescue;
            if (! $checks['active_and_available']) {
                $failureReasons[] = "Volunteer {$volunteerCode} is inactive, unavailable, or already assigned.";
            }

            $skillsLower = strtolower((string) ($volunteer->skills ?? ''));
            $neededKeywords = [];
            if ($expectedSkill) {
                $neededKeywords[] = strtolower($expectedSkill);
            }
            if (is_array($sos->required_resources)) {
                foreach ($sos->required_resources as $res) {
                    if (is_string($res) && trim($res) !== '') {
                        $neededKeywords[] = strtolower(trim($res));
                    }
                }
            }
            foreach (array_unique($neededKeywords) as $kw) {
                if ($kw !== '' && str_contains($skillsLower, $kw)) {
                    $checks['skill_match'] = true;
                    break;
                }
            }
            if (! $checks['skill_match']) {
                $failureReasons[] = "Volunteer {$volunteerCode} skills ('{$volunteer->skills}') do not match SOS needs.";
            }

            // Role authorization
            if ($actor->isAdmin()) {
                $checks['authorization'] = true;
            } elseif ($actor->isOrganization()) {
                $orgId = (int) $actor->organization_id;
                $sosOrgId = (int) ($sos->organization_id ?? $sos->shelter?->organization_id ?? 0);
                $volOrgId = (int) ($volunteer->organization_id ?? 0);
                $checks['authorization'] = ($orgId > 0 && $sosOrgId === $orgId && ($volOrgId === 0 || $volOrgId === $orgId));
            } elseif ($actor->isCampAdmin()) {
                $camp = Shelter::find((int) $actor->shelter_id);
                $checks['authorization'] = $camp !== null
                    && (int) $sos->shelter_id === (int) $camp->shelter_id
                    && $this->verificationService->isVolunteerAuthorizedForCamp($volunteer, $camp);
            }
            if (! $checks['authorization']) {
                $failureReasons[] = 'Organization or camp authorization does not permit assigning this volunteer to the SOS.';
            }

            // Road routing check (live GPS or camp fallback; never Haversine for ETA)
            $freshCutoff = now()->subMinutes(max(1, (int) config('disaster.volunteer_location_freshness_minutes', 30)));
            $hasLiveGps = $volunteer->current_latitude !== null && $volunteer->current_longitude !== null;
            $isFresh = $hasLiveGps && $volunteer->location_shared_at && $volunteer->location_shared_at->greaterThanOrEqualTo($freshCutoff);

            $originLat = null;
            $originLng = null;
            if ($isFresh) {
                $originLat = (float) $volunteer->current_latitude;
                $originLng = (float) $volunteer->current_longitude;
                $gpsSource = 'live_gps';
            } elseif ($volunteer->shelter && $volunteer->shelter->latitude !== null && $volunteer->shelter->longitude !== null) {
                $originLat = (float) $volunteer->shelter->latitude;
                $originLng = (float) $volunteer->shelter->longitude;
                $gpsSource = 'camp_fallback';
            }

            if ($originLat !== null && $originLng !== null && $sos->latitude !== null && $sos->longitude !== null) {
                $route = $this->routingProvider->route($originLat, $originLng, (float) $sos->latitude, (float) $sos->longitude);
                $routeStatus = $route->routeStatus;
                if ($route->isAvailable()) {
                    $checks['road_route_available'] = true;
                    $roadDistanceKm = $route->distanceKm();
                    $etaMinutes = $route->travelTimeMinutes();
                } else {
                    $failureReasons[] = "Road route unavailable ({$route->failureReason}).";
                }
            } else {
                $failureReasons[] = 'Missing valid volunteer or SOS GPS coordinates for road routing.';
            }

            $sosTerminal = in_array(strtolower((string) $sos->status), ['resolved', 'completed', 'cancelled', 'rejected'], true);
            $checks['dispatch_permitted'] = ! $sosTerminal && $checks['authorization'];
            if ($sosTerminal) {
                $failureReasons[] = "SOS {$sos->simulation_code} is in terminal state '{$sos->status}'.";
            }
        }

        $allPassed = ! in_array(false, $checks, true);
        $recommendedAlternative = null;

        if (! $allPassed && $sos->latitude !== null && $sos->longitude !== null) {
            try {
                $nearby = $this->nearbyVolunteerService->findNearbyForSos($sos, $actor, [
                    'radius_km' => 100.0,
                    'skill' => $expectedSkill,
                ]);
                $alt = $nearby['recommended_volunteer'] ?? ($nearby['volunteers'][0] ?? null);
                if (! $alt && $expectedSkill !== null) {
                    $nearbyAny = $this->nearbyVolunteerService->findNearbyForSos($sos, $actor, ['radius_km' => 100.0]);
                    $alt = $nearbyAny['recommended_volunteer'] ?? ($nearbyAny['volunteers'][0] ?? null);
                }
                if ($alt) {
                    $recommendedAlternative = [
                        'volunteer_id' => $alt['volunteer_id'],
                        'volunteer_code' => $alt['volunteer_code'],
                        'name' => $alt['volunteer_name'] ?? $alt['name'],
                        'skills' => $alt['skills'],
                        'gps_source' => $alt['location_source'],
                        'road_distance_km' => $alt['road_distance_km'],
                        'estimated_travel_time_minutes' => $alt['estimated_travel_time_minutes'],
                        'reason' => $alt['recommendation_reason'] ?? 'Nearest eligible alternative volunteer in authorized scope.',
                    ];
                }
            } catch (\Throwable) {
                $recommendedAlternative = null;
            }
        }

        return [
            'sos_id' => $sos->id,
            'sos_code' => $sos->simulation_code ?? $sos->request_number,
            'tracking_code' => $sos->request_number,
            'suggested_volunteer_code' => $volunteerCode,
            'expected_skill' => $expectedSkill,
            'scenario_note' => $scenarioNote,
            'passed' => $allPassed,
            'checks' => $checks,
            'failure_reasons' => $failureReasons,
            'gps_source' => $gpsSource,
            'routing_provider' => $this->routingProvider->providerName(),
            'route_status' => $routeStatus,
            'road_distance_km' => $roadDistanceKm,
            'estimated_travel_time_minutes' => $etaMinutes,
            'recommended_alternative' => $recommendedAlternative,
        ];
    }
}
