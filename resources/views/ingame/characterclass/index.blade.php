@extends('ingame.layouts.main')

@section('content')

    <div id="characterclassselectioncomponent" class="maincontent">
        <div id="characterclassselection">
            <div id="inhalt">
                <div class="header small" id="planet">
                    <h2>{{ __('Class Selection') }}</h2>
                </div>
                <div class="c-left shortCorner"></div>
                <div class="c-right shortCorner"></div>
                <div class="boxWrapper">
                    <div class="header">
                    </div>
                    <div class="content">
                        <h2>{{ __('Choose Your Class') }}</h2>
                        <p>{{ __('Choose a class to gain its bonuses. You can change your class from the upper-right menu.') }}</p>
                        <div class="characterclass boxes">
                            @foreach($classes as $class)
                                <div class="characterclass box {{ $currentClass && $currentClass->value === $class->value ? 'selected' : '' }}"
                                     data-character-class-id="{{ $class->value }}"
                                     data-character-class-name="{{ __($class->getName()) }}"
                                     data-character-class-price="{{ $changeCost }}">
                                    <div class="buttons">
                                        @if($currentClass && $currentClass->value === $class->value)
                                            <a class="deactivate-it deactivate" href="javascript:void(0);" onclick="deselectCharacterClass()">
                                                <span>{{ __('Deactivate') }}</span>
                                            </a>
                                        @else
                                            @if($isFreeSelection)
                                                <a class="build-it" href="javascript:void(0);" onclick="selectCharacterClass({{ $class->value }}, @js(__($class->getName())), {{ $changeCost }})">
                                                    <span>{{ __('Select for Free') }}</span>
                                                </a>
                                            @elseif($darkMatter >= $changeCost)
                                                <a class="build-it" href="javascript:void(0);" onclick="selectCharacterClass({{ $class->value }}, @js(__($class->getName())), {{ $changeCost }})">
                                                    <span>{{ __('Buy for') }}<br>{{ number_format($changeCost) }} {{ __('Dark Matter') }}</span>
                                                </a>
                                            @else
                                                <a class="build-it_disabled nodarkmatter" href="/premium">
                                                    <span>{{ __('Buy for') }}<br>{{ number_format($changeCost) }} {{ __('Dark Matter') }}</span>
                                                </a>
                                            @endif
                                        @endif
                                    </div>
                                    <div class="sprite characterclass large {{ $class->getMachineName() }}"></div>
                                    <div class="boxClassBoni">
                                        <h2>{{ __($class->getName()) }}</h2>
                                        <ul>
                                            @foreach($class->getBonuses() as $bonus)
                                                <li class="characterclass bonus">{{ $bonus }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    <div class="shipinfo">
                                        <span>{{ $class->getClassShipName() }}</span>
                                        <div class="shipdescription">{{ $class->getShipDescription() }}</div>
                                        <div class="sprite ship small ship{{ $class->getClassShipId() }}"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <br>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        function selectCharacterClass(classId, className, price) {
            let message = '';
            @if($isFreeSelection)
                message = @js(__('Activate :name for free?')).replace(':name', className);
            @else
                message = @js(__('Spend :price Dark Matter to activate :name and give up your current class?')).replace(':name', className).replace(':price', price.toLocaleString(document.documentElement.lang));
            @endif

            errorBoxDecision(
                @js(__('Select Character Class')),
                message,
                @js(__('Confirm')),
                @js(__('Cancel')),
                function() {
                    fetch('{{ route('characterclass.select') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            characterClassId: classId,
                            revision: @js($revision)
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            fadeBox(@js(__('Character class activated.')), false);
                            setTimeout(function() {
                                location.reload();
                            }, 1000);
                        } else if (data.lackingDM) {
                            errorBoxDecision(
                                @js(__('Not enough Dark Matter')),
                                @js(__('t_ingame.ajax_object.err_no_dark_matter')),
                                @js(__('Buy Dark Matter')),
                                @js(__('Cancel')),
                                function() {
                                    window.location.href = '/premium';
                                }
                            );
                        } else {
                            fadeBox(data.message, true);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        fadeBox(@js(__('An error occurred. Please try again.')), true);
                    });
                }
            );
        }

        function deselectCharacterClass() {
            errorBoxDecision(
                @js(__('Deactivate Character Class')),
                @js($changeCost ? __('Deactivate your class? Selecting a class again costs :price Dark Matter.', ['price' => number_format($changeCost)]) : __('Deactivate your class? You can choose another class for free.')),
                @js(__('Deactivate')),
                @js(__('Cancel')),
                function() {
                    fetch('{{ route('characterclass.deselect') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ revision: @js($revision) })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            fadeBox(@js(__('Character class deactivated.')), false);
                            setTimeout(function() {
                                location.reload();
                            }, 1000);
                        } else {
                            fadeBox(data.message, true);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        fadeBox(@js(__('An error occurred. Please try again.')), true);
                    });
                }
            );
        }
    </script>

@endsection
