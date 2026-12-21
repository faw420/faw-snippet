import {
	Card,
	CardBody,
	Button,
	ToggleControl,
} from '@wordpress/components';

import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { useNavigate } from 'react-router-dom';

import './list_item.css'


function ListItem({ item }) {

	// Configuration
	const navigate = useNavigate();

	const typeLabels = {
		1: 'PHP',
		2: 'CSS',
		3: 'JavaScript',
		4: 'Embedded PHP',
	};

	// State
	const [enabled, setEnabled] = useState(Boolean(Number(item.enabled)));
	const [isUpdating, setIsUpdating] = useState(false);

	// Handlers
	const handleToggle = async (nextEnabled) => {
		setIsUpdating(true);

		try {
			await apiFetch({
				path: `/faw-snippet/v1/snippets/${item.id}`,
				method: 'PATCH',
				data: {
					enabled: nextEnabled,
				},
			});

			setEnabled(nextEnabled);

		} catch (error) {
			console.error('Failed to update snippet:', error);

		} finally {
			setIsUpdating(false);
		}
	};

	const handleEdit = () => {
        navigate(`/snippets/${item.id}/edit`)
	};

	// Render
	return (
		<li>
            <Card className='card'>
                <CardBody className='card-body'>
                    <div className='item-wrapper'>
					<div className='item-title-wrapper'>
						<h2 className='item-title'>{item.name}</h2>
						<p>{typeLabels[item.type] || 'Unknown'}</p>
					</div>
						<ToggleControl
							label={enabled ? 'Enabled' : 'Disabled'}
							checked={enabled}
							disabled={isUpdating}
							onChange={handleToggle}
						/>
					</div>
                    <div className='item-wrapper'>
						{item.slug}
						<Button
							className='edit-button'
							variant="secondary"
							onClick={handleEdit}
						>
							Edit
						</Button>
					</div>
                </CardBody>
            </Card>
        </li>
	);
}

export default ListItem;