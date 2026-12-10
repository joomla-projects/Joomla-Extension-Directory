/**
 * Rating star field
 */
(function($) {
	$(document).ready(function(){
		let ratingSelectors = [];
		$('.rating-selector').each(function(index) {
			const widget = $(this);
			let el = widget.find('.rating-stars');
			let input = widget.find('input[type=hidden]').first();
			let range = widget.find('.rating-range');
			let liveRating = widget.find('.live-rating');
			let emptyRating = widget.find('.rating-stars-empty');
			let noScore = widget.find('.no-score');
			noScore.toggle(input[0].value < 0.5);
			emptyRating[0].value = input[0].value < 0.5 ? 1 : 0;

			// The range input is the keyboard and screen reader control; the stars follow it.
			const describe = (value) => value > 0
				? Joomla.Text._('COM_JED_RATING_VALUE_TEXT').replace('%1$s', value).replace('%2$s', ratingText(value))
				: Joomla.Text._('COM_JED_SCORE_NOT_SCORED');
			const showValue = (value) => {
				const rated = value > 0;
				input[0].value = rated ? value : -1;
				emptyRating[0].value = rated ? 0 : 1;
				range[0].value = rated ? value : 0;
				range[0].setAttribute('aria-valuetext', describe(value));
				liveRating[0].textContent = rated ? ratingText(value) : '';
				liveRating.toggleClass('muted', false);
				widget.toggleClass('rated', rated);
				noScore.toggle(!rated);
				if (rated) {
					el.closest('.control-group').removeClass('error');
				}
			};
			range[0].setAttribute('aria-valuetext', describe(parseFloat(input[0].value)));

			ratingSelectors[index] = raterJs( {
				// starSize:screen.width > 435 ? 32 : 23,
				starSize: 32,
				rating: input[0].value > 0 ? parseFloat(input[0].value) : 0,
				max: 5,
				step: 0.5,
				showToolTip: false,
				element: el[0],
				rateCallback:function rateCallback(rating, done) {
					rating = rating == 0 ? -1 : rating;
					this.setRating(rating);
					showValue(rating);
					done();
				},
				onHover:function(currentIndex, currentRating) {
					noScore.hide();
					widget.toggleClass('rated',true);
					liveRating[0].textContent = ratingText(currentIndex);
					liveRating.toggleClass('muted',true);
				},
				onLeave:function(currentIndex, currentRating) {
					liveRating.toggleClass('muted',false);
					if ( emptyRating[0].value == 1 ) {
						noScore.show();
						liveRating[0].textContent = '';
						widget.toggleClass('rated',false);
					} else {
						liveRating[0].textContent = ratingText(currentRating);
						widget.toggleClass('rated',true);
						noScore.hide();
					}
				}
			});

			range.on('input change', function() {
				const value = parseFloat(this.value);
				if (value > 0) {
					ratingSelectors[index].setRating(value);
				} else {
					ratingSelectors[index].clear();
				}
				showValue(value);
			});

			widget.find('.clear-rating').on('click',function(e) {
				e.preventDefault();
				ratingSelectors[index].clear();
				showValue(0);
				range.trigger('focus');
			});
		});

		function ratingText(rating) {
			switch(true) {
				case (rating > 0 && rating <= 1):
					return Joomla.Text._('COM_JED_RATING_VERY_POOR');
				case (rating > 1 && rating <= 2):
					return Joomla.Text._('COM_JED_RATING_POOR');
				case (rating > 2 && rating <= 3):
					return Joomla.Text._('COM_JED_RATING_OK');
				case (rating > 3 && rating <= 4):
					return Joomla.Text._('COM_JED_RATING_GOOD');
				case (rating > 4 && rating <= 5):
					return Joomla.Text._('COM_JED_RATING_EXCELLENT');
				default:
					return '';
			}
		}

	});
})(jQuery);
