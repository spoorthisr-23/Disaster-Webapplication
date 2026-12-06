<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case GOVERNMENT = 'government';
    case NGO = 'ngo';
    case HOSPITAL = 'hospital';
    case VOLUNTEER = 'volunteer';
    case AFFECTED_PERSON = 'affected_person';
}